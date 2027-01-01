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
use question_display_options;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');

#[CoversClass(\qtype_sketch_question::class)]
/**
 * Tests for the question definition.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch_question
 */
final class question_test extends \advanced_testcase {
    /**
     * Completeness, summary and sameness.
     */
    public function test_responses(): void {
        $this->resetAfterTest();
        $q = \test_question_maker::make_question('sketch', 'plain');
        $empty = ['answer' => '{"v":1,"items":[]}'];
        $drawn = ['answer' => \qtype_sketch_test_helper::DRAWING];
        $this->assertFalse($q->is_complete_response($empty));
        $this->assertFalse($q->is_complete_response([]));
        $this->assertTrue($q->is_complete_response($drawn));
        $this->assertSame(get_string('pleasedraw', 'qtype_sketch'), $q->get_validation_error($empty));
        $this->assertSame('', $q->get_validation_error($drawn));
        $this->assertSame('Drawing: 1 strokes, 1 shapes, 1 labels', $q->summarise_response($drawn));
        $this->assertNull($q->summarise_response($empty));
        $this->assertTrue($q->is_same_response($drawn, $drawn));
        $this->assertFalse($q->is_same_response($empty, $drawn));
        // Leaving a page unchanged sends the drawing as the server printed it.
        $printed = ['answer' => $q->get_model($drawn)->to_json()];
        $this->assertSame($drawn, $printed);
        $spaced = ['answer' => str_replace(',', ', ', $drawn['answer'])];
        $this->assertTrue($q->is_same_response($spaced, ['answer' => $q->get_model($spaced)->to_json()]));
        $this->assertNull($q->get_correct_response());
        $this->assertSame(['answer' => PARAM_RAW], $q->get_expected_data());
    }

    /**
     * A drawing stays visible when the limit for new drawings is lowered later.
     */
    public function test_lower_limit_keeps_drawings(): void {
        $this->resetAfterTest();
        $q = \test_question_maker::make_question('sketch', 'plain');
        $drawn = ['answer' => json_encode(['v' => 1, 'items' => [
            ['id' => 'a', 'k' => 'ink', 'd' => 'M1 1' . str_repeat('L10.5 20.5', 5000) . 'Z', 'c' => '#000000'],
        ]])];
        $this->assertTrue($q->is_complete_response($drawn));
        set_config('maxresponsekb', 32, 'qtype_sketch');
        $this->assertTrue($q->is_complete_response($drawn));
        $this->assertSame(1, $q->get_model($drawn)->counts()['strokes']);
    }

    /**
     * The limit holds for requests that bypass the page. Stored drawings are graded again as they are.
     */
    public function test_new_drawings_over_the_limit_are_refused(): void {
        $this->resetAfterTest();
        $q = \test_question_maker::make_question('sketch', 'plain');
        set_config('maxresponsekb', 32, 'qtype_sketch');
        $drawing = static fn(int $length): array => ['answer' => json_encode(['v' => 1, 'items' => [
            ['id' => 'a', 'k' => 'ink', 'd' => 'M1 1' . str_repeat('L10.5 20.5', $length) . 'Z', 'c' => '#000000'],
        ]])];
        $small = ['answer' => \qtype_sketch_test_helper::DRAWING];
        [$large, $larger, $medium] = [$drawing(5000), $drawing(6000), $drawing(4000)];
        // Graded again: nothing is sent.
        $this->assertFalse($q->is_same_response($small, $large));
        try {
            $_POST = ['q1:1_answer' => $large['answer']];
            $this->assertTrue($q->is_same_response($small, $large));
            $this->assertTrue($q->is_same_response([], $large));
            // A drawing that was stored before the limit was lowered can be changed, but does not grow.
            $_POST = ['q1:1_answer' => $medium['answer']];
            $this->assertFalse($q->is_same_response($large, $medium));
            $_POST = ['q1:1_answer' => $larger['answer']];
            $this->assertTrue($q->is_same_response($large, $larger));
            $_POST = ['q1:1_answer' => $small['answer']];
            $this->assertFalse($q->is_same_response([], $small));
            // The app sends its answers in a list.
            $_POST = ['attemptid' => '5', 'data' => [['name' => 'q1:1_answer', 'value' => $large['answer']]]];
            $this->assertTrue($q->is_same_response($small, $large));
            // Nobody could look at a drawing of more than 4 MB, so it is not stored, whatever way it came.
            $_POST = [];
            $this->assertTrue($q->is_same_response($small, $drawing(450000)));
        } finally {
            $_POST = [];
        }
    }

    /**
     * The model answer is only for graders or when the right answer is shown.
     */
    public function test_model_visibility(): void {
        $this->resetAfterTest();
        $options = new question_display_options();
        $options->rightanswer = question_display_options::HIDDEN;
        $options->manualcomment = question_display_options::VISIBLE;
        $this->assertFalse(\qtype_sketch_question::may_see_model($options));
        $options->manualcomment = question_display_options::EDITABLE;
        $this->assertTrue(\qtype_sketch_question::may_see_model($options));
        // A separate request for the image of the grading page: visible comment with a link to its form.
        $options->manualcomment = question_display_options::VISIBLE;
        $options->manualcommentlink = new \moodle_url('/mod/quiz/comment.php');
        $this->assertTrue(\qtype_sketch_question::may_see_model($options));
        $options->manualcommentlink = null;
        $options->manualcomment = question_display_options::HIDDEN;
        $options->rightanswer = question_display_options::VISIBLE;
        $this->assertTrue(\qtype_sketch_question::may_see_model($options));
    }
}
