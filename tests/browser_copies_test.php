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
     * After the submission the drawing is named once more, however late the next page is opened, and then forgotten.
     */
    public function test_forgotten_after_submission(): void {
        global $DB, $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setup_quiz();
        $qaids = array_map(fn() => $this->make_attempt(false), range(1, 10));
        $this->setUser($this->student);
        $keys = array_map(fn($qaid) => $this->open_page($qaid), $qaids);
        $this->assertSame([], browser_copies::arrived());
        $this->assertSame($keys, array_column(browser_copies::arrived(), 'key'));
        // Open questions stay remembered, and one query is enough for all of them.
        $reads = $DB->perf_get_reads();
        $this->assertSame([], browser_copies::arrived());
        $this->assertSame(1, $DB->perf_get_reads() - $reads);
        $this->assertCount(10, $SESSION->qtype_sketch_open);

        $last = str_replace('50', '70', \qtype_sketch_test_helper::DRAWING);
        foreach ($qaids as $qaid) {
            $quba = $this->usage($qaid);
            $quba->process_action($quba->get_first_question_number(), ['answer' => $last]);
            $quba->finish_all_questions();
            \question_engine::save_questions_usage_by_activity($quba);
        }
        $expected = array_map(fn($key) => ['key' => $key, 'hash' => browser_copies::hash($last)], $keys);
        $this->assertSame($expected, browser_copies::arrived());
        $reads = $DB->perf_get_reads();
        $this->assertSame([], browser_copies::arrived());
        $this->assertSame(0, $DB->perf_get_reads() - $reads);
        $this->assertSame([], $SESSION->qtype_sketch_open);
    }

    /**
     * Drawings of a deleted attempt and those older than the copy in the browser are forgotten too.
     */
    public function test_forgotten_when_gone_or_old(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->setup_quiz();
        $qaids = array_map(fn() => $this->make_attempt(false), range(1, 3));
        $this->setUser($this->student);
        [, $old, $open] = array_map(fn($qaid) => $this->open_page($qaid), $qaids);
        browser_copies::arrived();
        \question_engine::delete_questions_usage_by_activity($this->usage($qaids[0])->get_id());
        $SESSION->qtype_sketch_open[$old]['time'] = time() - DAYSECS - 10;
        $this->assertSame([$open], array_column(browser_copies::arrived(), 'key'));
        $this->assertSame([$open], array_keys($SESSION->qtype_sketch_open));
    }

    /**
     * Shows the question to the student.
     *
     * @param int $qaid Id of the question attempt.
     * @return string Name of the copy in the browser.
     */
    private function open_page(int $qaid): string {
        global $PAGE;
        $PAGE->set_url('/');
        $quba = $this->usage($qaid);
        $slot = $quba->get_first_question_number();
        $quba->render_question($slot, new \question_display_options());
        return 'qtype_sketch:' . $this->student->id . ':' . $quba->get_id() . ':' . $slot;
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
