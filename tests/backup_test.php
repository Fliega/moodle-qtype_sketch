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
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

#[CoversClass(\backup_qtype_sketch_plugin::class)]
#[CoversClass(\restore_qtype_sketch_plugin::class)]
/**
 * Tests that backups carry sketch options, images and teacher annotation passes.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_qtype_sketch_plugin
 * @covers     \restore_qtype_sketch_plugin
 */
final class backup_test extends \advanced_testcase {
    /**
     * Duplicates a course with a question bank holding a sketch question with a background image.
     */
    public function test_duplicate_course(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Advanced Networking']);
        $qbank = $gen->create_module('qbank', ['course' => $course->id]);
        $context = \context_module::instance($qbank->cmid);
        $qgen = $gen->get_plugin_generator('core_question');
        $category = $qgen->create_question_category(['contextid' => $context->id]);
        $question = $qgen->create_question('sketch', 'plain', ['category' => $category->id, 'canvaswidth' => 1200]);
        get_file_storage()->create_file_from_string(['contextid' => $context->id, 'component' => 'qtype_sketch',
            'filearea' => 'bgimage', 'itemid' => $question->id, 'filepath' => '/', 'filename' => 'netzplan.png'], 'PNGDATA');

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $newcourse = $gen->create_course(['fullname' => 'Advanced Networking (copy)']);
        $rc = new \restore_controller(
            $backupid,
            $newcourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $options = $DB->get_records('qtype_sketch_options', ['canvaswidth' => 1200]);
        $this->assertCount(2, $options);
        $copy = array_values(array_filter($options, static fn($o) => (int)$o->questionid !== (int)$question->id))[0];
        $copyq = $DB->get_record('question', ['id' => $copy->questionid]);
        $files = $DB->get_records_select('files', "component = 'qtype_sketch' AND filearea = 'bgimage' AND itemid = ?
            AND filename = 'netzplan.png'", [$copyq->id]);
        $this->assertCount(1, $files);
    }

    /**
     * Backs up a course with user data and restores it into a new course.
     *
     * @param int $courseid
     * @param bool $users Include user data.
     * @return int New course id.
     */
    private function backup_and_restore(int $courseid, bool $users): int {
        global $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $packer = get_file_packer('application/vnd.moodle.backup');
        $folder = 'qtype-sketch-' . $backupid;
        $file->extract_to_pathname($packer, make_backup_temp_directory($folder));

        $newcourseid = \restore_dbops::create_new_course('Grundlagen (restored)', 'ET1R' . ($users ? 'U' : 'N'), 1);
        $rc = new \restore_controller(
            $folder,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value($users);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $newcourseid;
    }

    /**
     * A full backup with user data restores the passes on the restored attempts, with their authors.
     */
    public function test_annotations_survive_backup_and_restore(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('backup_general_users', 1, 'backup');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Grundlagen der Elektrotechnik', 'shortname' => 'ET1']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher', ['firstname' => 'Lena', 'lastname' => 'Weber']);
        $student = $gen->create_and_enrol($course, 'student', ['firstname' => 'Lukas', 'lastname' => 'Schneider']);
        $quizgen = $gen->get_plugin_generator('mod_quiz');
        $quiz = $quizgen->create_instance(['course' => $course->id, 'questionsperpage' => 0, 'grade' => 10]);
        $qgen = $gen->get_plugin_generator('core_question');
        $category = $qgen->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $qgen->create_question('sketch', 'plain', ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        \mod_quiz\quiz_settings::create((int)$quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();

        $this->setUser($student);
        $attempt = $quizgen->create_attempt($quiz->id, $student->id);
        $quizgen->submit_responses($attempt->id, [1 => \qtype_sketch_test_helper::DRAWING], false, true);
        $qaid = (int)$DB->get_field('question_attempts', 'id', ['questionusageid' => $attempt->uniqueid]);

        $this->setUser($teacher);
        $pass = \qtype_sketch\local\annotations::save(
            \qtype_sketch\local\annotations::attempt($qaid),
            0,
            '{"v":1,"items":[{"id":"p1","k":"pin","x":40,"y":40,"n":1}]}',
            '#1: Masseverbindung fehlt.',
            null
        );
        $DB->set_field('qtype_sketch_annotations', 'timemodified', 1797000000, ['id' => $pass->id]);

        $this->setAdminUser();
        $newcourseid = $this->backup_and_restore((int)$course->id, true);

        $restored = $DB->get_records_select('qtype_sketch_annotations', 'questionattemptid <> ?', [$qaid]);
        $this->assertCount(1, $restored);
        $copy = reset($restored);
        $this->assertSame('#1: Masseverbindung fehlt.', $copy->notes);
        $this->assertEquals($teacher->id, $copy->userid);
        $this->assertEquals(1797000000, $copy->timemodified);
        $this->assertStringContainsString('"k":"pin"', $copy->drawing);
        $newquiz = $DB->get_record('quiz', ['course' => $newcourseid], '*', MUST_EXIST);
        $newattempt = $DB->get_record('quiz_attempts', ['quiz' => $newquiz->id], '*', MUST_EXIST);
        $this->assertEquals(
            $newattempt->uniqueid,
            $DB->get_field('question_attempts', 'questionusageid', ['id' => $copy->questionattemptid])
        );
        $this->assertSame(1, $DB->count_records('qtype_sketch_annotations', ['questionattemptid' => $qaid]));

        // Without user data there are no attempts, so no passes either.
        $this->backup_and_restore((int)$course->id, false);
        $this->assertSame(2, $DB->count_records('qtype_sketch_annotations'));
    }

    /**
     * The options are restored in a process that has not used the question type yet, as on the command line.
     */
    #[RunInSeparateProcess]
    public function test_restore_loads_the_question_type(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/question/type/sketch/backup/moodle2/restore_qtype_sketch_plugin.class.php');
        $this->assertFalse(class_exists(\qtype_sketch::class, false));

        $step = $this->createStub(\restore_structure_step::class);
        $step->method('get_mappingid')->willReturn(1);
        $step->method('get_old_parentid')->willReturn(7);
        $step->method('get_new_parentid')->willReturn(4711);
        $plugin = new \restore_qtype_sketch_plugin('qtype', 'sketch', $step);
        $plugin->process_sketch(['id' => 1, 'canvaswidth' => 1200]);

        $options = $DB->get_record('qtype_sketch_options', ['questionid' => 4711], '*', MUST_EXIST);
        $this->assertEquals(1200, $options->canvaswidth);
        $this->assertEquals(\qtype_sketch::default_options()->canvasheight, $options->canvasheight);

        // A backup that was edited by hand.
        $DB->delete_records('qtype_sketch_options', ['questionid' => 4711]);
        $plugin->process_sketch(['id' => 2, 'bgtemplate' => str_repeat('x', 9), 'enabledtools' => 'laser,pen', 'canvaswidth' => 1]);
        $options = $DB->get_record('qtype_sketch_options', ['questionid' => 4711], '*', MUST_EXIST);
        $this->assertSame(['blank', 'pen'], [$options->bgtemplate, $options->enabledtools]);
        $this->assertEquals(200, $options->canvaswidth);
    }
}
