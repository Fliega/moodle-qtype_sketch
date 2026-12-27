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

namespace qtype_sketch\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use qtype_sketch\event\annotation_created;
use qtype_sketch\event\annotation_deleted;
use qtype_sketch\event\annotation_updated;
use qtype_sketch\local\annotations;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/sketch/tests/attempt_trait.php');

#[CoversClass(save_annotation::class)]
#[CoversClass(delete_annotation::class)]
#[CoversClass(get_annotations::class)]
#[CoversClass(annotations::class)]
#[CoversClass(\qtype_sketch\event\annotation_base::class)]
/**
 * Tests for the annotation web services, through the same path the AJAX service uses, and their events.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_sketch\external\save_annotation
 * @covers     \qtype_sketch\external\delete_annotation
 * @covers     \qtype_sketch\external\get_annotations
 * @covers     \qtype_sketch\local\annotations
 * @covers     \qtype_sketch\event\annotation_base
 */
final class annotations_test extends \advanced_testcase {
    use \qtype_sketch\attempt_trait;

    /** @var string A pass drawing with an arrow and a pin. */
    private const PASS = '{"v":1,"items":[{"id":"p1","k":"arrow","x1":10,"y1":10,"x2":90,"y2":40,"c":"#d93025","sw":3},' .
        '{"id":"p2","k":"pin","x":95,"y":45,"n":1}]}';

    /**
     * Calls a web service as the AJAX layer does.
     *
     * @param string $name
     * @param array $args
     * @return array
     */
    private function call(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        return external_api::call_external_function($name, $args);
    }

    /**
     * Create with only the attempt id, then update parts; each change is logged with the student as related user.
     */
    public function test_create_update_and_events(): void {
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();

        $created = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid]);
        $this->assertFalse($created['error'], json_encode($created));
        $pass = $created['data'];
        $this->assertSame('#d93025', $pass['color']);
        $this->assertSame('{"v":1,"items":[]}', $pass['drawing']);
        $this->assertTrue($pass['canedit']);

        // Notes only: the drawing and colour must stay untouched.
        $notes = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'notes' => '#1: Masseverbindung fehlt.', 'expectedmodified' => $pass['timemodified']]);
        $this->assertFalse($notes['error'], json_encode($notes));
        $this->assertSame('#1: Masseverbindung fehlt.', $notes['data']['notes']);
        $this->assertSame('#d93025', $notes['data']['color']);

        $drawn = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'drawing' => self::PASS, 'expectedmodified' => $notes['data']['timemodified']]);
        $this->assertFalse($drawn['error'], json_encode($drawn));
        $this->assertSame(['p1', 'p2'], array_column(json_decode($drawn['data']['drawing'], true)['items'], 'id'));
        $this->assertSame('#1: Masseverbindung fehlt.', $drawn['data']['notes']);
        $this->assertGreaterThan($notes['data']['timemodified'], $drawn['data']['timemodified']);

        $events = $sink->get_events();
        $this->assertInstanceOf(annotation_created::class, $events[0]);
        $this->assertInstanceOf(annotation_updated::class, $events[1]);
        $this->assertSame('notes', $events[1]->other['changed']);
        $this->assertSame('drawing', $events[2]->other['changed']);
        foreach ($events as $event) {
            $this->assertSame($this->quizcontext->id, (int)$event->contextid);
            $this->assertEquals($this->student->id, $event->relateduserid);
            $this->assertSame($qaid, $event->other['questionattemptid']);
            $this->assertStringContainsString("'{$this->teacher->id}'", $event->get_description());
            $this->assertStringNotContainsString('Masseverbindung', json_encode($event->get_data()));
        }
    }

    /**
     * Notes are plain text: signs that look like HTML come back unchanged.
     */
    public function test_notes_with_special_characters(): void {
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        $notes = 'n<30, R1 & R2 <b>größer</b> "光"';
        $saved = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'notes' => $notes]);
        $this->assertFalse($saved['error'], json_encode($saved));
        $this->assertSame($notes, $saved['data']['notes']);
        $list = $this->call('qtype_sketch_get_annotations', ['questionattemptid' => $qaid]);
        $this->assertFalse($list['error'], json_encode($list));
        $this->assertSame($notes, $list['data']['passes'][0]['notes']);
    }

    /**
     * A stale modification time is refused, so two windows never overwrite each other.
     */
    public function test_conflict(): void {
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        $pass = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid])['data'];
        $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'notes' => 'Erste Fassung', 'expectedmodified' => $pass['timemodified']]);
        $stale = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'notes' => 'Zweite Fassung', 'expectedmodified' => $pass['timemodified']]);
        $this->assertTrue($stale['error']);
        $this->assertSame('errorconflict', $stale['exception']->errorcode);

        // A note that happens to be the same does not hide that something else was changed.
        $same = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'notes' => 'Erste Fassung', 'expectedmodified' => $pass['timemodified']]);
        $this->assertSame('errorconflict', $same['exception']->errorcode);
    }

    /**
     * When the answer of the server is lost, the browser sends the whole pass again: no conflict with itself.
     */
    public function test_repeated_request(): void {
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        $pass = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid])['data'];
        $request = ['questionattemptid' => $qaid, 'annotationid' => $pass['id'], 'drawing' => self::PASS, 'notes' => 'n<30',
            'expectedmodified' => $pass['timemodified']];
        $first = $this->call('qtype_sketch_save_annotation', $request);
        $this->assertFalse($first['error'], json_encode($first));
        $again = $this->call('qtype_sketch_save_annotation', $request);
        $this->assertFalse($again['error'], json_encode($again));
        $this->assertSame($first['data']['timemodified'], $again['data']['timemodified']);
        $request['notes'] = 'n<40';
        $this->assertSame('errorconflict', $this->call('qtype_sketch_save_annotation', $request)['exception']->errorcode);
    }

    /**
     * A drawing over the size limit is refused, and the stored one stays as it is.
     */
    public function test_too_large(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        $pass = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'drawing' => self::PASS])['data'];
        set_config('maxresponsekb', 32, 'qtype_sketch');
        $huge = json_encode(['v' => 1, 'items' => [['id' => 'a', 'k' => 'ink', 'd' => 'M1 1' . str_repeat('L2 2', 9000) . 'Z']]]);
        $result = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'drawing' => $huge]);
        $this->assertTrue($result['error']);
        $this->assertSame('toolarge', $result['exception']->errorcode);
        $this->assertSame(
            ['p1', 'p2'],
            array_column(json_decode($DB->get_field('qtype_sketch_annotations', 'drawing', ['id' => $pass['id']]))->items, 'id')
        );
    }

    /**
     * Teachers edit only their own passes; deleting others' needs deleteanyannotation; students cannot annotate.
     */
    public function test_permissions(): void {
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $this->setUser($this->teacher);
        $pass = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid])['data'];

        $this->setUser($this->teacher2);
        $list = $this->call('qtype_sketch_get_annotations', ['questionattemptid' => $qaid]);
        $this->assertFalse($list['error']);
        $this->assertCount(1, $list['data']['passes']);
        $this->assertFalse($list['data']['passes'][0]['canedit']);
        $this->assertFalse($list['data']['passes'][0]['candelete']);
        $this->assertSame('Lena Weber', $list['data']['passes'][0]['fullname']);
        $edit = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid, 'annotationid' => $pass['id'],
            'notes' => 'Nicht meins']);
        $this->assertSame('errornotowner', $edit['exception']->errorcode);
        $delete = $this->call('qtype_sketch_delete_annotation', ['annotationid' => $pass['id']]);
        $this->assertTrue($delete['error']);
        $second = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid]);
        $this->assertSame('#188038', $second['data']['color']);

        $this->setUser($this->student);
        $student = $this->call('qtype_sketch_get_annotations', ['questionattemptid' => $qaid]);
        $this->assertTrue($student['error']);

        $this->setUser($this->teacher);
        $sink = $this->redirectEvents();
        $deleted = $this->call('qtype_sketch_delete_annotation', ['annotationid' => $second['data']['id']]);
        $this->assertFalse($deleted['error'], json_encode($deleted));
        $this->assertInstanceOf(annotation_deleted::class, $sink->get_events()[0]);
        $this->assertSame(1, $this->count_passes($qaid));
    }

    /**
     * With separate groups, teachers without access to all groups only reach students of their own groups.
     */
    public function test_separate_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt();
        $generator = $this->getDataGenerator();
        [$groupa, $groupb] = [$generator->create_group(['courseid' => $this->course->id]),
            $generator->create_group(['courseid' => $this->course->id])];
        $generator->create_group_member(['groupid' => $groupa->id, 'userid' => $this->teacher2->id]);
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->student->id]);

        // Without separate groups the pass can be made.
        $this->setUser($this->teacher2);
        $pass = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid]);
        $this->assertFalse($pass['error'], json_encode($pass));
        $calls = [
            'qtype_sketch_get_annotations' => ['questionattemptid' => $qaid],
            'qtype_sketch_save_annotation' => ['questionattemptid' => $qaid, 'annotationid' => $pass['data']['id'],
                'notes' => 'Another group'],
            'qtype_sketch_delete_annotation' => ['annotationid' => $pass['data']['id']],
        ];

        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->quizcontext->instanceid]);
        rebuild_course_cache((int)$this->course->id, true);
        foreach ($calls as $name => $args) {
            $result = $this->call($name, $args);
            $this->assertTrue($result['error'], $name);
            $this->assertSame('errornogroupaccess', $result['exception']->errorcode, $name);
        }
        $this->assertSame(1, $this->count_passes($qaid));

        // Editing teachers may access all groups.
        $this->setUser($this->teacher);
        $this->assertFalse($this->call('qtype_sketch_get_annotations', ['questionattemptid' => $qaid])['error']);

        // A common group is enough.
        $generator->create_group_member(['groupid' => $groupb->id, 'userid' => $this->teacher2->id]);
        $this->setUser($this->teacher2);
        foreach ($calls as $name => $args) {
            $result = $this->call($name, $args);
            $this->assertFalse($result['error'], $name . json_encode($result));
        }
        $this->assertSame(0, $this->count_passes($qaid));
    }

    /**
     * Attempts still in progress cannot be annotated.
     */
    public function test_unfinished_attempt(): void {
        $this->resetAfterTest();
        $this->setup_quiz();
        $qaid = $this->make_attempt(false);
        $this->setUser($this->teacher);
        $result = $this->call('qtype_sketch_save_annotation', ['questionattemptid' => $qaid]);
        $this->assertSame('errornotfinished', $result['exception']->errorcode);
        $this->assertFalse($this->call('qtype_sketch_get_annotations', ['questionattemptid' => $qaid])['data']['finished']);
    }

    /**
     * Counts passes on an attempt.
     *
     * @param int $qaid
     * @return int
     */
    private function count_passes(int $qaid): int {
        global $DB;
        return $DB->count_records('qtype_sketch_annotations', ['questionattemptid' => $qaid]);
    }
}
