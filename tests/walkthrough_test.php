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
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');

#[CoversClass(\qtype_sketch_renderer::class)]
#[CoversClass(\qtype_sketch\output\sketch_area::class)]
/**
 * Walks a sketch question through an attempt: draw, submit, manual grading, review.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch_renderer
 * @covers     \qtype_sketch\output\sketch_area
 */
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
    /**
     * Deferred feedback: draw, finish, needs grading, then graded by a teacher.
     */
    public function test_deferred_feedback_manual_grading(): void {
        $q = \test_question_maker::make_question('sketch', 'plain');
        $this->start_attempt_at_question($q, 'deferredfeedback', 10);
        $this->check_current_state(question_state::$todo);
        $this->render();
        $this->assertStringContainsString('data-region="answer"', $this->currentoutput);
        $this->assertStringContainsString('qtype-sketch--attempt', $this->currentoutput);
        $this->assertStringContainsString('data-tool="pen"', $this->currentoutput);

        $this->process_submission(['answer' => \qtype_sketch_test_helper::DRAWING]);
        $this->check_current_state(question_state::$complete);

        $this->finish();
        $this->check_current_state(question_state::$needsgrading);
        $this->render();
        $this->assertStringContainsString('qtype-sketch--review', $this->currentoutput);
        $this->assertStringContainsString('R1 = 50 Ω', $this->currentoutput);
        $this->assertStringNotContainsString('data-region="answer"', $this->currentoutput);

        $this->manual_grade('Saubere Zeichnung.', 8.5, FORMAT_HTML);
        $this->check_current_state(question_state::$mangrpartial);
        $this->check_current_mark(8.5);
    }

    /**
     * An empty canvas is not an answer.
     */
    public function test_empty_drawing_is_not_complete(): void {
        $q = \test_question_maker::make_question('sketch', 'plain');
        $this->start_attempt_at_question($q, 'deferredfeedback', 10);
        $this->process_submission(['answer' => '{"v":1,"items":[{"id":"e","k":"erase","d":"M0 0L9 9","sw":5}]}']);
        $this->check_current_state(question_state::$todo);
        $this->finish();
        $this->check_current_state(question_state::$gaveup);
    }

    /**
     * Each attempt builds on the last: the new attempt starts with the old drawing and shows it as a ghost.
     */
    public function test_builds_on_last(): void {
        $q = \test_question_maker::make_question('sketch', 'plain');
        $this->start_attempt_at_question($q, 'deferredfeedback', 10);
        $this->process_submission(['answer' => \qtype_sketch_test_helper::DRAWING]);
        $this->finish();
        $oldqa = $this->get_question_attempt();

        $q2 = \test_question_maker::make_question('sketch', 'plain');
        $this->quba = \question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $this->quba->set_preferred_behaviour('deferredfeedback');
        $this->slot = $this->quba->add_question($q2, 10);
        $this->quba->start_question_based_on($this->slot, $oldqa);
        $this->assertSame(\qtype_sketch_test_helper::DRAWING, $this->get_question_attempt()->get_last_qt_var('answer'));
        $this->render();
        $this->assertStringContainsString('qtype-sketch-ghost', $this->currentoutput);
    }

    /**
     * A regrade after the question was edited keeps the drawing and the mark, and shows the paper of the new version.
     */
    public function test_regrade_with_a_new_version(): void {
        $this->start_attempt_at_question(\test_question_maker::make_question('sketch', 'plain'), 'deferredfeedback', 10);
        $this->process_submission(['answer' => \qtype_sketch_test_helper::DRAWING]);
        $this->finish();
        $this->manual_grade('Good.', 8.5, FORMAT_HTML);

        $edited = \test_question_maker::make_question('sketch', 'plain');
        $edited->canvaswidth = 1200;
        $edited->enabledtools = 'pen';
        $this->quba->regrade_question($this->slot, true, null, $edited);
        $this->check_current_mark(8.5);
        $this->assertSame(\qtype_sketch_test_helper::DRAWING, $this->get_question_attempt()->get_last_qt_var('answer'));
        $this->render();
        $this->assertStringContainsString('viewBox="0 0 1200 600"', $this->currentoutput);
        $this->assertStringContainsString('R1 = 50 Ω', $this->currentoutput);
    }

    /**
     * Neither the page of a running attempt nor the review of a student holds the model answer or the tools of a teacher.
     */
    public function test_page_of_a_student(): void {
        $this->start_attempt_at_question(\test_question_maker::make_question('sketch', 'plain'), 'deferredfeedback', 10);
        $this->process_submission(['answer' => \qtype_sketch_test_helper::DRAWING]);
        $this->render();
        $this->assertStringNotContainsString('modelanswer', $this->currentoutput);
        $this->assertStringNotContainsString('data-action="newpass"', $this->currentoutput);
        $this->finish();
        $this->displayoptions->manualcomment = \question_display_options::VISIBLE;
        $this->render();
        $this->assertStringNotContainsString('modelanswer', $this->currentoutput);
        $this->assertStringNotContainsString('data-action="newpass"', $this->currentoutput);
    }
}
