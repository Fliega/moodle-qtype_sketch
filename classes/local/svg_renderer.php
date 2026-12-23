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
 * Builds SVG from validated drawings: review pages, summaries, and the first paint before JavaScript runs.
 *
 * The same layering is used by amd/src/model.js, so a drawing looks identical on the server and in the editor:
 * background (template and image), the previous attempt as a ghost, the student layer, then one group per
 * annotation pass. Only values from {@see model} reach the output, and every attribute is escaped.
 *
 * Rubber strokes cut only what was drawn before them: each run of rubber strokes becomes a luminance mask
 * around everything drawn so far, and later strokes stay outside it.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class svg_renderer {
    /** @var int Grid spacing in px, also used for snapping. */
    public const GRID = 25;

    /** @var float Opacity of the previous attempt shown as a ghost. */
    public const GHOST_OPACITY = 0.22;

    /** @var int Width of the drawing in px. */
    private int $width;

    /** @var int Height of the drawing in px. */
    private int $height;

    /** @var string Unique prefix for ids inside this SVG. */
    private string $prefix;

    /** @var int Counter for mask ids. */
    private int $masks = 0;

    /**
     * Constructor.
     *
     * @param int $width
     * @param int $height
     * @param string $prefix Unique per drawing on the page, letters, digits and dashes.
     */
    public function __construct(int $width, int $height, string $prefix) {
        $this->width = $width;
        $this->height = $height;
        $this->prefix = preg_replace('/[^a-zA-Z0-9-]/', '-', $prefix) ?? 'qtype-sketch';
    }

    /**
     * The complete picture.
     *
     * @param array $layers Keys: template (string), image (url|null), ghost (model|null), student (model),
     *     annotations (list of ['id' => int, 'color' => string, 'model' => model]), label (string).
     * @return string SVG markup.
     */
    public function render(array $layers): string {
        $out = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" class="qtype-sketch-svg" viewBox="0 0 %d %d" ' .
            'width="%d" height="%d" role="img" aria-label="%s">',
            $this->width,
            $this->height,
            $this->width,
            $this->height,
            self::esc($layers['label'] ?? '')
        );
        $out .= $this->background((string)($layers['template'] ?? 'blank'), $layers['image'] ?? null);
        if (!empty($layers['ghost']) && $layers['ghost']->has_content()) {
            $out .= '<g class="qtype-sketch-ghost" opacity="' . self::GHOST_OPACITY . '" aria-hidden="true">' .
                $this->items($layers['ghost']->items(), 'g') . '</g>';
        }
        $out .= '<g class="qtype-sketch-student">' . $this->items(($layers['student'] ?? model::empty())->items(), 's') . '</g>';
        foreach ($layers['annotations'] ?? [] as $pass) {
            $out .= sprintf(
                '<g class="qtype-sketch-annotation" data-annotation-id="%d" style="--qtype-sketch-pass:%s">',
                (int)$pass['id'],
                model::colour($pass['color'] ?? null)
            ) .
                $this->items($pass['model']->items(), 'a' . (int)$pass['id'], model::colour($pass['color'] ?? null)) . '</g>';
        }
        return $out . '</svg>';
    }

    /**
     * Background colour, template pattern and optional image.
     *
     * @param string $template
     * @param string|null $image URL of the teacher's background image.
     * @return string
     */
    public function background(string $template, ?string $image): string {
        $out = sprintf(
            '<rect class="qtype-sketch-paper" x="0" y="0" width="%d" height="%d" fill="#ffffff"/>',
            $this->width,
            $this->height
        );
        $pattern = $this->pattern($template);
        if ($pattern !== '') {
            $id = $this->prefix . '-pattern';
            $out .= '<defs>' . sprintf(
                '<pattern id="%s" width="%d" height="%d" patternUnits="userSpaceOnUse">%s</pattern>',
                $id,
                self::GRID,
                self::GRID,
                $pattern
            ) . '</defs>' .
                sprintf(
                    '<rect x="0" y="0" width="%d" height="%d" fill="url(#%s)" aria-hidden="true"/>',
                    $this->width,
                    $this->height,
                    $id
                );
        }
        if ($image) {
            $out .= sprintf('<image class="qtype-sketch-bgimage" href="%s" x="0" y="0" width="%d" height="%d" ' .
                'preserveAspectRatio="xMidYMid meet"/>', self::esc($image), $this->width, $this->height);
        }
        return $out;
    }

    /**
     * Pattern content for a template.
     *
     * @param string $template
     * @return string
     */
    private function pattern(string $template): string {
        $g = self::GRID;
        return match ($template) {
            'grid' => "<path d=\"M{$g} 0L0 0L0 {$g}\" fill=\"none\" stroke=\"#d6dbe3\" stroke-width=\"1\"/>",
            'dotgrid' => '<circle cx="1.5" cy="1.5" r="1.5" fill="#b9c1cc"/>',
            'lined' => "<path d=\"M0 {$g}L{$g} {$g}\" fill=\"none\" stroke=\"#cdd8e8\" stroke-width=\"1\"/>",
            default => '',
        };
    }

    /**
     * Shapes in order, with rubber strokes turned into masks.
     *
     * @param array $items Validated items.
     * @param string $scope Short id part that keeps mask ids unique between layers.
     * @param string|null $passcolour Colour of pins in an annotation pass.
     * @return string
     */
    public function items(array $items, string $scope, ?string $passcolour = null): string {
        $content = '';
        $erasers = [];
        $flush = function () use (&$content, &$erasers, $scope): void {
            if (!$erasers) {
                return;
            }
            $id = $this->prefix . '-' . $scope . '-m' . (++$this->masks);
            $paths = '';
            foreach ($erasers as $erase) {
                $paths .= sprintf('<path d="%s" fill="none" stroke="#000000" stroke-width="%s" stroke-linecap="round" ' .
                    'stroke-linejoin="round"/>', self::esc($erase['d']), self::n($erase['sw']));
            }
            $content = sprintf(
                '<mask id="%s" maskUnits="userSpaceOnUse" x="0" y="0" width="%d" height="%d">' .
                '<rect x="0" y="0" width="%d" height="%d" fill="#ffffff"/>%s</mask><g mask="url(#%s)">%s</g>',
                $id,
                $this->width,
                $this->height,
                $this->width,
                $this->height,
                $paths,
                $id,
                $content
            );
            $erasers = [];
        };
        foreach ($items as $item) {
            if ($item['k'] === 'erase') {
                $erasers[] = $item;
                continue;
            }
            $flush();
            $content .= $this->item($item, $passcolour);
        }
        $flush();
        return $content;
    }

    /**
     * One shape.
     *
     * @param array $item
     * @param string|null $passcolour
     * @return string
     */
    public function item(array $item, ?string $passcolour = null): string {
        $id = ' data-id="' . self::esc($item['id']) . '"';
        $stroke = static fn(array $i) => sprintf(' fill="none" stroke="%s" stroke-width="%s" stroke-linecap="round" ' .
            'stroke-linejoin="round"', $i['c'], self::n($i['sw']));
        switch ($item['k']) {
            case 'ink':
                return sprintf('<path%s d="%s" fill="%s"/>', $id, self::esc($item['d']), $item['c']);
            case 'hl':
                return sprintf('<path%s d="%s"%s stroke-opacity="0.35"/>', $id, self::esc($item['d']), $stroke($item));
            case 'line':
                return sprintf(
                    '<line%s x1="%s" y1="%s" x2="%s" y2="%s"%s/>',
                    $id,
                    self::n($item['x1']),
                    self::n($item['y1']),
                    self::n($item['x2']),
                    self::n($item['y2']),
                    $stroke($item)
                );
            case 'arrow':
                return sprintf(
                    '<g%s><line x1="%s" y1="%s" x2="%s" y2="%s"%s/><path d="%s" fill="%s"/></g>',
                    $id,
                    self::n($item['x1']),
                    self::n($item['y1']),
                    self::n($item['x2']),
                    self::n($item['y2']),
                    $stroke($item),
                    self::arrowhead($item),
                    $item['c']
                );
            case 'rect':
                return sprintf(
                    '<rect%s x="%s" y="%s" width="%s" height="%s"%s/>',
                    $id,
                    self::n($item['x']),
                    self::n($item['y']),
                    self::n($item['w']),
                    self::n($item['h']),
                    $stroke($item)
                );
            case 'ellipse':
                return sprintf(
                    '<ellipse%s cx="%s" cy="%s" rx="%s" ry="%s"%s/>',
                    $id,
                    self::n($item['cx']),
                    self::n($item['cy']),
                    self::n($item['rx']),
                    self::n($item['ry']),
                    $stroke($item)
                );
            case 'text':
            case 'stamp':
                return sprintf(
                    '<text%s x="%s" y="%s" font-size="%s" fill="%s" class="qtype-sketch-label">%s</text>',
                    $id,
                    self::n($item['x']),
                    self::n($item['y']),
                    self::n($item['fs']),
                    $item['c'],
                    self::esc($item['s'])
                );
            case 'pin':
                $colour = $passcolour ?? '#d93025';
                return sprintf(
                    '<g%s class="qtype-sketch-pin" transform="translate(%s %s)"><circle r="14" fill="%s"/>' .
                    '<text text-anchor="middle" dy="5" font-size="13" font-weight="700" fill="#ffffff">#%d</text></g>',
                    $id,
                    self::n($item['x']),
                    self::n($item['y']),
                    $colour,
                    $item['n']
                );
        }
        return '';
    }

    /**
     * Arrowhead triangle at the end of a line, scaled with the stroke.
     *
     * @param array $item
     * @return string Path data.
     */
    public static function arrowhead(array $item): string {
        $angle = atan2($item['y2'] - $item['y1'], $item['x2'] - $item['x1']);
        $size = max(10.0, $item['sw'] * 4);
        $spread = M_PI / 7;
        $points = [
            [$item['x2'], $item['y2']],
            [$item['x2'] - $size * cos($angle - $spread), $item['y2'] - $size * sin($angle - $spread)],
            [$item['x2'] - $size * cos($angle + $spread), $item['y2'] - $size * sin($angle + $spread)],
        ];
        return sprintf(
            'M%s %sL%s %sL%s %sZ',
            self::n($points[0][0]),
            self::n($points[0][1]),
            self::n($points[1][0]),
            self::n($points[1][1]),
            self::n($points[2][0]),
            self::n($points[2][1])
        );
    }

    /**
     * Compact number output, at most one decimal.
     *
     * @param float|int $value
     * @return string
     */
    public static function n($value): string {
        $text = number_format((float)$value, 1, '.', '');
        return str_ends_with($text, '.0') ? substr($text, 0, -2) : $text;
    }

    /**
     * Escapes for attributes and text.
     *
     * @param string $value
     * @return string
     */
    private static function esc(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
