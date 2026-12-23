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

namespace qtype_sketch\task;

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_sketch\local\annotations;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/sketch/tests/attempt_trait.php');

#[CoversClass(cleanup_annotations::class)]
#[CoversClass(\qtype_sketch\event\annotations_purged::class)]
/**
 * Tests for the cleanup of passes whose attempt was deleted.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch\task\cleanup_annotations
 * @covers     \qtype_sketch\event\annotations_purged
 */
final class cleanup_annotations_test extends \advanced_testcase {
    use \qtype_sketch\attempt_trait;

    /**
     * Orphaned passes are removed and logged as automatic; others stay.
     */
    public function test_cleanup(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_quiz();
        $kept = $this->make_attempt();
        $gone = $this->make_attempt();
        $this->setUser($this->teacher);
        annotations::save(annotations::attempt($kept), 0, null, 'bleibt', null);
        annotations::save(annotations::attempt($gone), 0, null, 'verwaist', null);
        $usage = $DB->get_field('question_attempts', 'questionusageid', ['id' => $gone]);
        \question_engine::delete_questions_usage_by_activity((int)$usage);

        $sink = $this->redirectEvents();
        ob_start();
        (new cleanup_annotations())->execute();
        $output = ob_get_clean();
        $this->assertStringContainsString('removed 1 annotation', $output);
        $this->assertSame(['bleibt'], array_values($DB->get_fieldset_select('qtype_sketch_annotations', 'notes', '1 = 1')));
        $event = $sink->get_events()[0];
        $this->assertInstanceOf(\qtype_sketch\event\annotations_purged::class, $event);
        $this->assertEquals(0, $event->userid);
        $this->assertTrue($event->other['automatic']);
        $this->assertSame(1, $event->other['count']);
    }
}
