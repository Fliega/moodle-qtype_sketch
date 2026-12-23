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
 * Renderer for qtype_sketch.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Renders sketch questions.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_sketch_renderer extends qtype_renderer {
    /**
     * Question text, the drawing widget and validation message.
     *
     * @param question_attempt $qa
     * @param question_display_options $options
     * @return string
     */
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        $question = $qa->get_question();
        $output = html_writer::div($question->format_questiontext($qa), 'qtext');

        $area = new \qtype_sketch\output\sketch_area($qa, $options);
        $data = $area->export_for_template($this);
        $output .= $this->render_from_template('qtype_sketch/editor', $data);
        if ($area->mode() === 'attempt') {
            $this->page->requires->js_call_amd('qtype_sketch/editor', 'init', ['#' . $data['uniqid']]);
        } else if ($area->mode() === 'grading') {
            $this->page->requires->js_call_amd('qtype_sketch/annotations', 'init', ['#' . $data['uniqid']]);
        } else {
            $this->page->requires->js_call_amd('qtype_sketch/view', 'init', ['#' . $data['uniqid']]);
        }

        if ($qa->get_state() === question_state::$invalid) {
            $output .= html_writer::div(
                $question->get_validation_error(['answer' => $qa->get_last_qt_var('answer')]),
                'validationerror'
            );
        }
        return $output;
    }
}
