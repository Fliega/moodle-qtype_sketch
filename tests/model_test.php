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

namespace qtype_sketch;

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_sketch\local\model;
use qtype_sketch\local\svg_renderer;
use qtype_sketch\local\tools;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');

#[CoversClass(model::class)]
#[CoversClass(svg_renderer::class)]
#[CoversClass(tools::class)]
/**
 * Tests for the vector model, the SVG renderer and tool governance.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch\local\model
 * @covers     \qtype_sketch\local\svg_renderer
 * @covers     \qtype_sketch\local\tools
 */
final class model_test extends \advanced_testcase {
    /**
     * Hostile and malformed shapes are dropped one by one; valid ones are kept and normalised.
     */
    public function test_validation_drops_only_bad_items(): void {
        $this->resetAfterTest();
        $json = json_encode(['v' => 1, 'items' => [
            ['id' => 'a1', 'k' => 'ink', 'd' => 'M10 20L30.5 40Q50 60 70 80Z', 'c' => '#1D4ED8', 't' => 12],
            ['id' => 'a2', 'k' => 'ink', 'd' => 'M1 1L2 2" onload="alert(1)'],
            ['id' => 'a3', 'k' => 'script', 'd' => 'M1 1L2 2'],
            ['id' => 'a4', 'k' => 'line', 'x1' => 1, 'y1' => 2, 'x2' => '3', 'y2' => 4],
            ['id' => 'a1', 'k' => 'stamp', 'x' => 1, 'y' => 2, 's' => 'Ω'],
            ['id' => 'A5', 'k' => 'rect', 'x' => 1, 'y' => 2, 'w' => 3, 'h' => 4],
            ['id' => 'a6', 'k' => 'ellipse', 'cx' => 1e9, 'cy' => 2, 'rx' => 3, 'ry' => 4],
            ['id' => 'a7', 'k' => 'text', 'x' => 5, 'y' => 5, 's' => "Spannung\x07 U", 'fs' => 20, 'c' => 'red'],
            ['id' => 'a8', 'k' => 'pin', 'x' => 1, 'y' => 1, 'n' => 1],
        ]]);
        $model = model::parse($json);
        $this->assertSame(['a1', 'a7'], array_column($model->items(), 'id'));
        $this->assertSame(7, $model->dropped());
        $this->assertSame('#1d4ed8', $model->items()[0]['c']);
        $this->assertSame('Spannung  U', $model->items()[1]['s']);
        $this->assertSame('#1d4ed8', $model->items()[1]['c']);
        $this->assertSame($model->to_json(), model::parse($model->to_json())->to_json());

        $annotation = model::parse($json, model::ANNOTATION_KINDS);
        $this->assertContains('a8', array_column($annotation->items(), 'id'));
    }

    /**
     * Paths in every notation of the editor are kept; checking a broken path takes no noticeable time.
     */
    public function test_paths(): void {
        $this->resetAfterTest();
        $drawing = static fn(string $path, int $count = 1): string => json_encode(['v' => 1, 'items' => array_map(
            static fn(int $i): array => ['id' => 'a' . $i, 'k' => 'ink', 't' => 1, 'd' => $path, 'c' => '#000000'],
            range(1, $count)
        )]);
        $valid = ['M1 2', 'M10 10L50 20L50 24L10 14Z', 'M-1.5,2.25 L 3,4 C1 2 3 4 5 6 Z', 'M0 0 11 11 22 22',
            'M0 0Q1 2 3 4ZM5 5L6 6', 'M0 0' . str_repeat('L11.5 -11.5', 30000) . 'Z'];
        foreach ($valid as $path) {
            $this->assertSame([$path], array_column(model::parse($drawing($path))->items(), 'd'));
        }
        foreach (['', '1 2', 'M1', 'M1 2L3', 'M1 2A3 4', 'M1 2L3 4"', 'M1..2 3', 'M99999 1', "M1 2\0"] as $path) {
            $this->assertSame([], model::parse($drawing($path))->items(), $path);
        }

        $start = microtime(true);
        $model = model::parse($drawing('M0 0' . str_repeat(' 11 11', 16) . ' x', 3000));
        $this->assertLessThan(2, microtime(true) - $start);
        $this->assertSame([], $model->items());
        $this->assertSame(3000, $model->dropped());
    }

    /**
     * Not a drawing, too large, or only rubber strokes: nothing to grade.
     */
    public function test_empty_cases(): void {
        $this->resetAfterTest();
        $this->assertFalse(model::parse(null)->has_content());
        $this->assertFalse(model::parse('<svg onload="x"/>')->has_content());
        $this->assertFalse(model::parse('{"v":2,"items":[]}')->has_content());
        $this->assertFalse(model::parse('{"v":1,"items":[{"id":"e","k":"erase","d":"M0 0L1 1","sw":5}]}')->has_content());
        set_config('maxresponsekb', 32, 'qtype_sketch');
        $huge = json_encode(['v' => 1, 'items' => array_fill(
            0,
            2000,
            ['id' => 'x', 'k' => 'ink', 'd' => 'M1 1L2 2Z', 'c' => '#000000']
        )]);
        $this->assertGreaterThan(32 * 1024, strlen($huge));
        $this->assertSame([], model::parse($huge)->items());
        $this->assertTrue(model::parse(\qtype_sketch_test_helper::DRAWING)->has_content());
        $this->assertSame(
            ['strokes' => 1, 'shapes' => 1, 'labels' => 1, 'erasures' => 0, 'pins' => 0],
            model::parse(\qtype_sketch_test_helper::DRAWING)->counts()
        );
    }

    /**
     * The SVG is well-formed, escapes text, and rubber strokes cut only what was drawn before them.
     */
    public function test_svg_rendering(): void {
        $this->resetAfterTest();
        $model = model::parse('{"v":1,"items":[{"id":"a","k":"ink","d":"M0 0L10 10Z","c":"#000000"},' .
            '{"id":"b","k":"erase","d":"M0 0L5 5","sw":8},{"id":"c","k":"arrow","x1":0,"y1":0,"x2":100,"y2":0,' .
            '"c":"#ff0000","sw":3},{"id":"d","k":"text","x":1,"y":2,"s":"<b>x</b> & y","fs":20}]}');
        $pass = model::parse('{"v":1,"items":[{"id":"p","k":"pin","x":5,"y":5,"n":2}]}', model::ANNOTATION_KINDS);
        $svg = (new svg_renderer(400, 300, 'q1:answer'))->render(['template' => 'grid', 'student' => $model,
            'annotations' => [['id' => 4, 'color' => '#188038', 'model' => $pass]], 'label' => 'Zeichnung "1"']);

        $doc = new \DOMDocument();
        $this->assertTrue($doc->loadXML($svg));
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt; &amp; y', $svg);
        $this->assertStringNotContainsString('<b>', $svg);
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('s', 'http://www.w3.org/2000/svg');
        $masked = $xpath->query('//s:g[@mask]');
        $this->assertSame(1, $masked->length);
        $this->assertSame(1, $xpath->query('.//*[@data-id="a"]', $masked->item(0))->length);
        $this->assertSame(0, $xpath->query('.//*[@data-id="c"]', $masked->item(0))->length);
        $this->assertSame(1, $xpath->query('//s:g[@data-annotation-id="4"]//s:text[.="#2"]')->length);
        $this->assertSame(1, $xpath->query('//s:pattern')->length);
    }

    /**
     * Students get the intersection of site and question tools, in toolbar order.
     */
    public function test_tool_governance(): void {
        $this->resetAfterTest();
        $this->assertSame(tools::ALL, tools::site_allowed());
        set_config('sitetools', 'pen,rect,text,stamps', 'qtype_sketch');
        $this->assertSame(['pen', 'text'], tools::effective('text,highlighter,pen,unknown'));
        set_config('stamps', 'Ω Σ toolongsymbol Ω', 'qtype_sketch');
        $this->assertSame(['Ω', 'Σ'], tools::stamps());
        set_config('maxresponsekb', 0, 'qtype_sketch');
        $this->assertSame(512 * 1024, tools::max_bytes());
    }
}
