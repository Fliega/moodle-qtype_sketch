<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace qtype_sketch\local;

/**
 * The vector model of a drawing: the only form in which drawings are stored.
 *
 * Drawings are kept as an ordered list of shapes, not as SVG markup. Every value is checked against a strict
 * whitelist (shape kinds, number ranges, colour syntax, path commands), and SVG is generated from the model by
 * {@see svg_renderer}. Nothing a browser sends can therefore become markup, script or an external reference.
 * The order of the list is the drawing order, which is what stroke replay shows.
 *
 * Format, version 1: {"v":1,"items":[{"id":"a1","k":"ink","d":"M1 2L3 4Z","c":"#1d4ed8","t":1200}, ...]}
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model {
    /** @var int Format version. */
    public const VERSION = 1;

    /** @var int Maximum number of shapes in one drawing. */
    public const MAX_ITEMS = 5000;

    /** @var int Maximum length of one path. */
    public const MAX_PATH = 40000;

    /** @var string[] Shape kinds a student drawing may contain. */
    public const STUDENT_KINDS = ['ink', 'hl', 'line', 'arrow', 'rect', 'ellipse', 'text', 'stamp', 'erase'];

    /** @var string[] Shape kinds an annotation pass may contain. */
    public const ANNOTATION_KINDS = ['ink', 'hl', 'line', 'arrow', 'rect', 'ellipse', 'text', 'stamp', 'pin'];

    /** @var float Coordinates outside this range are refused. */
    private const COORD_LIMIT = 20000.0;

    /** @var array Validated items. */
    private array $items;

    /** @var int Items dropped during validation. */
    private int $dropped;

    /**
     * Use {@see self::parse()} or {@see self::empty()}.
     *
     * @param array $items
     * @param int $dropped
     */
    private function __construct(array $items, int $dropped = 0) {
        $this->items = $items;
        $this->dropped = $dropped;
    }

    /**
     * An empty drawing.
     *
     * @return self
     */
    public static function empty(): self {
        return new self([]);
    }

    /**
     * Parses and validates a stored or submitted drawing.
     *
     * Invalid shapes are dropped one by one, so a single bad value never loses the rest of a student's work.
     * Input that is not a drawing at all, or exceeds the size limit, gives an empty model.
     *
     * @param string|null $json
     * @param string[] $kinds Allowed kinds, {@see self::STUDENT_KINDS} or {@see self::ANNOTATION_KINDS}.
     * @param int|null $maxbytes Size limit, defaults to the site setting.
     * @return self
     */
    public static function parse(?string $json, array $kinds = self::STUDENT_KINDS, ?int $maxbytes = null): self {
        if ($json === null || $json === '' || strlen($json) > ($maxbytes ?? tools::max_bytes())) {
            return self::empty();
        }
        $data = json_decode($json, true, 8);
        if (!is_array($data) || ($data['v'] ?? null) !== self::VERSION || !isset($data['items']) || !is_array($data['items'])) {
            return self::empty();
        }
        $items = [];
        $dropped = 0;
        $seen = [];
        foreach (array_slice($data['items'], 0, self::MAX_ITEMS) as $raw) {
            $item = is_array($raw) ? self::clean_item($raw, $kinds) : null;
            if ($item === null || isset($seen[$item['id']])) {
                $dropped++;
                continue;
            }
            $seen[$item['id']] = true;
            $items[] = $item;
        }
        return new self($items, $dropped + max(0, count($data['items']) - self::MAX_ITEMS));
    }

    /**
     * Validates one shape. Returns only known keys, typed.
     *
     * @param array $raw
     * @param string[] $kinds
     * @return array|null Null when the shape is invalid.
     */
    private static function clean_item(array $raw, array $kinds): ?array {
        $kind = $raw['k'] ?? null;
        if (!is_string($kind) || !in_array($kind, $kinds, true)) {
            return null;
        }
        $id = $raw['id'] ?? null;
        if (!is_string($id) || !preg_match('/^[a-z0-9]{1,16}$/', $id)) {
            return null;
        }
        $item = ['id' => $id, 'k' => $kind, 't' => self::int($raw['t'] ?? 0, 0, PHP_INT_MAX) ?? 0];
        $num = static fn(string $key, float $min = -self::COORD_LIMIT, float $max = self::COORD_LIMIT) =>
            self::num($raw[$key] ?? null, $min, $max);

        switch ($kind) {
            case 'ink':
            case 'erase':
            case 'hl':
                $d = self::path($raw['d'] ?? null);
                if ($d === null) {
                    return null;
                }
                $item['d'] = $d;
                if ($kind !== 'erase') {
                    $item['c'] = self::colour($raw['c'] ?? null);
                }
                if ($kind !== 'ink') {
                    $item['sw'] = $num('sw', 0.5, 120.0) ?? 12.0;
                }
                break;
            case 'line':
            case 'arrow':
                foreach (['x1', 'y1', 'x2', 'y2'] as $key) {
                    if (($item[$key] = $num($key)) === null) {
                        return null;
                    }
                }
                $item['c'] = self::colour($raw['c'] ?? null);
                $item['sw'] = $num('sw', 0.5, 60.0) ?? 3.0;
                break;
            case 'rect':
                foreach (['x', 'y'] as $key) {
                    if (($item[$key] = $num($key)) === null) {
                        return null;
                    }
                }
                $item['w'] = $num('w', 0.0, self::COORD_LIMIT);
                $item['h'] = $num('h', 0.0, self::COORD_LIMIT);
                if ($item['w'] === null || $item['h'] === null) {
                    return null;
                }
                $item['c'] = self::colour($raw['c'] ?? null);
                $item['sw'] = $num('sw', 0.5, 60.0) ?? 3.0;
                break;
            case 'ellipse':
                foreach (['cx', 'cy'] as $key) {
                    if (($item[$key] = $num($key)) === null) {
                        return null;
                    }
                }
                $item['rx'] = $num('rx', 0.0, self::COORD_LIMIT);
                $item['ry'] = $num('ry', 0.0, self::COORD_LIMIT);
                if ($item['rx'] === null || $item['ry'] === null) {
                    return null;
                }
                $item['c'] = self::colour($raw['c'] ?? null);
                $item['sw'] = $num('sw', 0.5, 60.0) ?? 3.0;
                break;
            case 'text':
            case 'stamp':
                foreach (['x', 'y'] as $key) {
                    if (($item[$key] = $num($key)) === null) {
                        return null;
                    }
                }
                $text = self::text($raw['s'] ?? null, $kind === 'stamp' ? 4 : 300);
                if ($text === null) {
                    return null;
                }
                $item['s'] = $text;
                $item['fs'] = $num('fs', 8.0, 160.0) ?? 24.0;
                $item['c'] = self::colour($raw['c'] ?? null);
                break;
            case 'pin':
                foreach (['x', 'y'] as $key) {
                    if (($item[$key] = $num($key)) === null) {
                        return null;
                    }
                }
                $item['n'] = self::int($raw['n'] ?? null, 1, 999);
                if ($item['n'] === null) {
                    return null;
                }
                break;
        }
        return $item;
    }

    /**
     * A finite number within range, rounded to 0.1 px.
     *
     * @param mixed $value
     * @param float $min
     * @param float $max
     * @return float|null
     */
    private static function num($value, float $min, float $max): ?float {
        if (!is_int($value) && !is_float($value)) {
            return null;
        }
        $value = (float)$value;
        if (!is_finite($value) || $value < $min || $value > $max) {
            return null;
        }
        return round($value, 1);
    }

    /**
     * An integer within range.
     *
     * @param mixed $value
     * @param int $min
     * @param int $max
     * @return int|null
     */
    private static function int($value, int $min, int $max): ?int {
        if (!is_int($value) && !(is_float($value) && floor($value) === $value)) {
            return null;
        }
        $value = (int)$value;
        return ($value < $min || $value > $max) ? null : $value;
    }

    /**
     * A colour in #rrggbb form; anything else becomes the default ink.
     *
     * @param mixed $value
     * @return string
     */
    public static function colour($value): string {
        return (is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value)) ? strtolower($value) : '#1d4ed8';
    }

    /**
     * An absolute SVG path with only M, L, Q, C and Z commands and plain numbers.
     *
     * @param mixed $value
     * @return string|null
     */
    private static function path($value): ?string {
        if (!is_string($value) || $value === '' || strlen($value) > self::MAX_PATH) {
            return null;
        }
        // The possessive quantifiers never split a number again, so the time grows only with the length of the path.
        if (!preg_match('/^M[-0-9.]++[ ,][-0-9.]++(?:[ ,]*+[MLQCZ]?+[ ,]*+[-0-9.]++[ ,][-0-9.]++|[ ,]*+Z)*+$/', $value)) {
            return null;
        }
        foreach (preg_split('/[^-0-9.]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $number) {
            if (!is_numeric($number) || abs((float)$number) > self::COORD_LIMIT) {
                return null;
            }
        }
        return $value;
    }

    /**
     * Plain text without control characters.
     *
     * @param mixed $value
     * @param int $max Maximum length in characters.
     * @return string|null
     */
    private static function text($value, int $max): ?string {
        if (!is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '');
        if ($value === '' || \core_text::strlen($value) > $max) {
            return null;
        }
        return $value;
    }

    /**
     * The validated shapes, in drawing order.
     *
     * @return array
     */
    public function items(): array {
        return $this->items;
    }

    /**
     * How many shapes validation dropped.
     *
     * @return int
     */
    public function dropped(): int {
        return $this->dropped;
    }

    /**
     * Whether the drawing contains anything visible.
     *
     * Rubber strokes alone do not count: erasing an empty canvas is not an answer.
     *
     * @return bool
     */
    public function has_content(): bool {
        foreach ($this->items as $item) {
            if ($item['k'] !== 'erase') {
                return true;
            }
        }
        return false;
    }

    /**
     * Counts shapes by group, for summaries.
     *
     * @return array{strokes:int, shapes:int, labels:int, erasures:int, pins:int}
     */
    public function counts(): array {
        $counts = ['strokes' => 0, 'shapes' => 0, 'labels' => 0, 'erasures' => 0, 'pins' => 0];
        foreach ($this->items as $item) {
            $group = match ($item['k']) {
                'ink', 'hl' => 'strokes',
                'line', 'arrow', 'rect', 'ellipse' => 'shapes',
                'text', 'stamp' => 'labels',
                'erase' => 'erasures',
                'pin' => 'pins',
            };
            $counts[$group]++;
        }
        return $counts;
    }

    /**
     * Canonical JSON of the validated model.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode(
            ['v' => self::VERSION, 'items' => $this->items],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
        );
    }
}
