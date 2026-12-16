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

/**
 * Shared set-up for tests that need a finished sketch attempt.
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace qtype_sketch;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/sketch/tests/helper.php');

/**
 * Creates a quiz context with a teacher, a student and a submitted sketch attempt.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait attempt_trait {

    /** @var \stdClass Course. */
    protected \stdClass $course;

    /** @var \context_module Quiz context. */
    protected \context_module $quizcontext;

    /** @var \stdClass Teacher (Dr. Lena Weber). */
    protected \stdClass $teacher;

    /** @var \stdClass Second teacher (Prof. James Carter). */
    protected \stdClass $teacher2;

    /** @var \stdClass Student (Lukas Schneider). */
    protected \stdClass $student;

    /**
     * Creates the course, users and quiz.
     */
    protected function setup_quiz(): void {
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['fullname' => 'Grundlagen der Elektrotechnik']);
        $quiz = $gen->create_module('quiz', ['course' => $this->course->id]);
        $this->quizcontext = \context_module::instance($quiz->cmid);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Lena', 'lastname' => 'Weber']);
        $this->teacher2 = $gen->create_and_enrol($this->course, 'teacher', ['firstname' => 'James', 'lastname' => 'Carter']);
        $this->student = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'Lukas', 'lastname' => 'Schneider']);
    }

    /**
     * A sketch attempt by the student, optionally finished.
     *
     * @param bool $finish
     * @return int Question attempt id.
     */
    protected function make_attempt(bool $finish = true): int {
        $this->setUser($this->student);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $questiondata = $generator->create_question('sketch', 'plain', ['category' => $category->id]);
        $question = \question_bank::load_question($questiondata->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $this->quizcontext);
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($question, 10);
        $quba->start_all_questions();
        $quba->process_action($slot, ['answer' => \qtype_sketch_test_helper::DRAWING]);
        if ($finish) {
            $quba->finish_all_questions();
        }
        \question_engine::save_questions_usage_by_activity($quba);
        $this->setUser(null);
        return (int)$quba->get_question_attempt($slot)->get_database_id();
    }
}
