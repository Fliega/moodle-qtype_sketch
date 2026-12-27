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

namespace qtype_sketch;

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_sketch\local\browser_copies;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/attempt_trait.php');

#[CoversClass(browser_copies::class)]
/**
 * Tests for the message to the browser that a drawing has arrived.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch\local\browser_copies
 */
final class browser_copies_test extends \advanced_testcase {
    use attempt_trait;

    /**
     * The hash is the one that the browser calculates, also for signs of two units.
     */
    public function test_hash(): void {
        $this->assertSame('c4h06c', browser_copies::hash("R1 = 50 Ω, \u{1F600} ok"));
        $this->assertSame('1rtlygl', browser_copies::hash('a1 b2'));
    }

    /**
     * Each stored drawing is named once, whether an autosave or a page brought it.
     */
    public function test_arrived(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setup_quiz();
        $qaid = $this->make_attempt(false);
        $this->setUser($this->student);
        $quba = $this->usage($qaid);
        $slot = $quba->get_first_question_number();
        $this->assertSame([], browser_copies::arrived());

        $PAGE->set_url('/');
        $quba->render_question($slot, new \question_display_options());
        $key = 'qtype_sketch:' . $this->student->id . ':' . $quba->get_id() . ':' . $slot;
        $stored = ['key' => $key, 'hash' => browser_copies::hash(\qtype_sketch_test_helper::DRAWING)];
        // Nothing on the page with the drawing itself, once on the next one.
        $this->assertSame([], browser_copies::arrived());
        $this->assertSame([$stored], browser_copies::arrived());
        $this->assertSame([], browser_copies::arrived());

        $second = str_replace('50', '60', \qtype_sketch_test_helper::DRAWING);
        $quba->process_autosave($slot, ['answer' => $second]);
        \question_engine::save_questions_usage_by_activity($quba);
        $this->assertSame([['key' => $key, 'hash' => browser_copies::hash($second)]], browser_copies::arrived());

        // The student went back to the first drawing.
        $quba = $this->usage($qaid);
        $quba->process_action($slot, ['answer' => \qtype_sketch_test_helper::DRAWING]);
        $quba->finish_all_questions();
        \question_engine::save_questions_usage_by_activity($quba);
        $this->assertSame([$stored], browser_copies::arrived());
    }

    /**
     * The usage of an attempt, loaded again.
     *
     * @param int $qaid Id of the question attempt.
     * @return \question_usage_by_activity
     */
    private function usage(int $qaid): \question_usage_by_activity {
        global $DB;
        $usageid = $DB->get_field('question_attempts', 'questionusageid', ['id' => $qaid], MUST_EXIST);
        return \question_engine::load_questions_usage_by_activity($usageid);
    }
}
