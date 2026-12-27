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
 * Drawing tools and the three-level governance: site, question, runtime.
 *
 * The tools a student gets are always the intersection of what the site allows now and what the teacher enabled
 * for the question. A tool switched off by the admin later disappears from existing questions too.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tools {
    /** @var string[] Every tool, in toolbar order. */
    public const ALL = ['pen', 'highlighter', 'rubber_eraser', 'object_eraser', 'line', 'arrow', 'rect', 'ellipse', 'text',
        'stamps', 'autobeautify', 'grid_snap'];

    /** @var string Default symbol palette, separated by spaces. */
    public const DEFAULT_STAMPS = 'Ω Σ θ μ ∫ → ° π Δ ≈ ≤ ≥ √ ±';

    /** @var string[] Background templates. */
    public const TEMPLATES = ['blank', 'grid', 'dotgrid', 'lined'];

    /**
     * Tools the site allows.
     *
     * @return string[]
     */
    public static function site_allowed(): array {
        $config = get_config('qtype_sketch', 'sitetools');
        if ($config === false || $config === null) {
            return self::ALL;
        }
        return self::normalise($config);
    }

    /**
     * Cleans a comma-separated or array list into known tools, in toolbar order.
     *
     * @param string|array $list
     * @return string[]
     */
    public static function normalise($list): array {
        $items = is_array($list) ? $list : explode(',', (string)$list);
        $items = array_map('trim', $items);
        return array_values(array_intersect(self::ALL, $items));
    }

    /**
     * The tools a student actually gets for a question.
     *
     * @param string $questiontools Comma-separated tools stored with the question.
     * @return string[]
     */
    public static function effective(string $questiontools): array {
        return array_values(array_intersect(self::site_allowed(), self::normalise($questiontools)));
    }

    /**
     * The symbol palette, at most 24 symbols of at most 4 characters each.
     *
     * @return string[]
     */
    public static function stamps(): array {
        $config = get_config('qtype_sketch', 'stamps');
        $raw = ($config === false || trim((string)$config) === '') ? self::DEFAULT_STAMPS : (string)$config;
        $symbols = [];
        foreach (preg_split('/\s+/u', trim($raw)) as $symbol) {
            if ($symbol !== '' && \core_text::strlen($symbol) <= 4) {
                $symbols[] = $symbol;
            }
        }
        return array_slice(array_values(array_unique($symbols)), 0, 24);
    }

    /** @var int Drawings up to this size are read, also when the limit for new drawings has been lowered since. */
    private const READ_BYTES = 4 * 1024 * 1024;

    /**
     * Size up to which a stored answer is read, in bytes.
     *
     * @return int
     */
    public static function read_bytes(): int {
        return max(self::READ_BYTES, self::max_bytes());
    }

    /**
     * Maximum stored size of one drawing in bytes.
     *
     * @return int
     */
    public static function max_bytes(): int {
        $kb = (int)get_config('qtype_sketch', 'maxresponsekb');
        return max(32, $kb ?: 512) * 1024;
    }
}
