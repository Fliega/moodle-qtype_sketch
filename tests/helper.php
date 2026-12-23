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
 * Test helper for qtype_sketch, used by the question generator ("template" plain).
 *
 * @package    qtype_sketch
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');

/**
 * Makes sketch questions for tests.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_sketch_test_helper extends question_test_helper {
    /** @var string A small valid drawing: one ink stroke, a rectangle and a label. */
    public const DRAWING = '{"v":1,"items":[{"id":"a1","k":"ink","t":1,"d":"M10 10L50 20L50 24L10 14Z","c":"#1d4ed8"},' .
        '{"id":"a2","k":"rect","t":2,"x":100,"y":100,"w":200,"h":80,"c":"#1d4ed8","sw":4},' .
        '{"id":"a3","k":"text","t":3,"x":120,"y":220,"s":"R1 = 50 Ω","fs":24,"c":"#1d4ed8"}]}';

    /**
     * Available templates.
     *
     * @return string[]
     */
    public function get_test_questions() {
        return ['plain'];
    }

    /**
     * A question definition.
     *
     * @return qtype_sketch_question
     */
    public function make_sketch_question_plain() {
        question_bank::load_question_definition_classes('sketch');
        $q = new qtype_sketch_question();
        test_question_maker::initialise_a_question($q);
        $q->name = 'Ohm circuit';
        $q->questiontext = 'Draw a series circuit with a 12 V source and R1 = 50 Ω.';
        $q->generalfeedback = '';
        $q->canvaswidth = 900;
        $q->canvasheight = 600;
        $q->bgtemplate = 'grid';
        $q->enabledtools = implode(',', \qtype_sketch\local\tools::ALL);
        $q->ghostprevious = 1;
        $q->qtype = question_bank::get_qtype('sketch');
        return $q;
    }

    /**
     * Form data, as submitted by the editing form.
     *
     * @return stdClass
     */
    public function get_sketch_question_form_data_plain() {
        $form = new stdClass();
        $form->name = 'Ohm circuit';
        $form->questiontext = ['text' => 'Draw a series circuit with a 12 V source and R1 = 50 Ω.', 'format' => FORMAT_HTML];
        $form->generalfeedback = ['text' => '', 'format' => FORMAT_HTML];
        $form->defaultmark = 10.0;
        $form->canvaswidth = 900;
        $form->canvasheight = 600;
        $form->bgtemplate = 'grid';
        $form->tools = array_fill_keys(\qtype_sketch\local\tools::ALL, 1);
        $form->ghostprevious = 1;
        $form->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        return $form;
    }

    /**
     * Stored question data.
     *
     * @return stdClass
     */
    public function get_sketch_question_data_plain() {
        $q = new stdClass();
        test_question_maker::initialise_question_data($q);
        $q->name = 'Ohm circuit';
        $q->qtype = 'sketch';
        $q->questiontext = 'Draw a series circuit with a 12 V source and R1 = 50 Ω.';
        $q->defaultmark = 10;
        $q->options = (object)[
            'canvaswidth' => 900, 'canvasheight' => 600, 'bgtemplate' => 'grid',
            'enabledtools' => implode(',', \qtype_sketch\local\tools::ALL), 'ghostprevious' => 1,
        ];
        return $q;
    }
}
