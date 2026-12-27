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
 * Editing form for qtype_sketch.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_sketch\local\tools;

/**
 * Form for creating and editing sketch questions.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_sketch_edit_form extends question_edit_form {
    /**
     * Drawing area, background, tools and attempts.
     *
     * @param MoodleQuickForm $mform
     */
    protected function definition_inner($mform) {
        $mform->addElement('header', 'drawingheader', get_string('drawingarea', 'qtype_sketch'));
        $mform->setExpanded('drawingheader');

        $size = [];
        $size[] = $mform->createElement('text', 'canvaswidth', get_string('canvaswidth', 'qtype_sketch'), ['size' => 5]);
        $size[] = $mform->createElement('static', 'canvasx', '', '×');
        $size[] = $mform->createElement('text', 'canvasheight', get_string('canvasheight', 'qtype_sketch'), ['size' => 5]);
        $size[] = $mform->createElement('static', 'canvaspx', '', get_string('px', 'qtype_sketch'));
        $mform->addGroup($size, 'canvassize', get_string('canvassize', 'qtype_sketch'), ' ', false);
        $mform->setType('canvaswidth', PARAM_INT);
        $mform->setType('canvasheight', PARAM_INT);
        $defaults = qtype_sketch::default_options();
        $mform->setDefault('canvaswidth', $this->get_default_value('canvaswidth', $defaults->canvaswidth));
        $mform->setDefault('canvasheight', $this->get_default_value('canvasheight', $defaults->canvasheight));
        $mform->addHelpButton('canvassize', 'canvassize', 'qtype_sketch');

        $templates = [];
        foreach (tools::TEMPLATES as $template) {
            $templates[$template] = get_string('template_' . $template, 'qtype_sketch');
        }
        $mform->addElement('select', 'bgtemplate', get_string('bgtemplate', 'qtype_sketch'), $templates);
        $mform->setDefault('bgtemplate', $this->get_default_value('bgtemplate', 'blank'));
        $mform->addHelpButton('bgtemplate', 'bgtemplate', 'qtype_sketch');

        $mform->addElement('filemanager', 'bgimage', get_string('bgimage', 'qtype_sketch'), null, qtype_sketch::file_options());
        $mform->addHelpButton('bgimage', 'bgimage', 'qtype_sketch');
        $mform->addElement(
            'filemanager',
            'modelanswer',
            get_string('modelanswer', 'qtype_sketch'),
            null,
            qtype_sketch::file_options()
        );
        $mform->addHelpButton('modelanswer', 'modelanswer', 'qtype_sketch');

        $mform->addElement('header', 'toolsheader', get_string('studenttools', 'qtype_sketch'));
        $allowed = tools::site_allowed();
        if (!$allowed) {
            $mform->addElement('static', 'notools', '', get_string('nositetools', 'qtype_sketch'));
        }
        $checkboxes = [];
        foreach ($allowed as $tool) {
            $checkboxes[] = $mform->createElement(
                'advcheckbox',
                $tool,
                '',
                get_string('tool_' . $tool, 'qtype_sketch'),
                ['group' => 1],
                [0, 1]
            );
        }
        if ($checkboxes) {
            $mform->addGroup($checkboxes, 'tools', get_string('studenttools', 'qtype_sketch'), '<br>', true);
            $mform->addHelpButton('tools', 'studenttools', 'qtype_sketch');
            // A default for one checkbox of a group wins over the values of the question, so it has to be the stored one.
            $enabled = tools::normalise($this->question->options->enabledtools ?? tools::ALL);
            foreach ($allowed as $tool) {
                $mform->setDefault("tools[{$tool}]", in_array($tool, $enabled, true) ? 1 : 0);
            }
        }

        $mform->addElement(
            'advcheckbox',
            'ghostprevious',
            get_string('ghostprevious', 'qtype_sketch'),
            get_string('ghostprevious_label', 'qtype_sketch')
        );
        $mform->setDefault('ghostprevious', $this->get_default_value('ghostprevious', 1));
        $mform->addHelpButton('ghostprevious', 'ghostprevious', 'qtype_sketch');
    }

    /**
     * Fills in options and prepares the file areas.
     *
     * @param stdClass $question
     * @return stdClass
     */
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        if (!empty($question->options)) {
            $question->canvaswidth = $question->options->canvaswidth;
            $question->canvasheight = $question->options->canvasheight;
            $question->bgtemplate = $question->options->bgtemplate;
            $question->ghostprevious = $question->options->ghostprevious;
            $enabled = tools::normalise($question->options->enabledtools);
            $question->tools = [];
            foreach (tools::ALL as $tool) {
                $question->tools[$tool] = in_array($tool, $enabled, true) ? 1 : 0;
            }
        }
        foreach (qtype_sketch::FILEAREAS as $area) {
            $draftid = file_get_submitted_draft_itemid($area);
            file_prepare_draft_area(
                $draftid,
                $this->context->id,
                'qtype_sketch',
                $area,
                $question->id ?? null,
                qtype_sketch::file_options()
            );
            $question->$area = $draftid;
        }
        return $question;
    }

    /**
     * Size range and at least one tool that can draw something.
     *
     * @param array $fromform
     * @param array $files
     * @return array
     */
    public function validation($fromform, $files) {
        $errors = parent::validation($fromform, $files);
        foreach (['canvaswidth', 'canvasheight'] as $field) {
            $value = (int)($fromform[$field] ?? 0);
            if ($value < 200 || $value > 4000) {
                $errors['canvassize'] = get_string('errorcanvassize', 'qtype_sketch');
            }
        }
        $checked = array_keys(array_filter($fromform['tools'] ?? []));
        $drawing = array_diff($checked, ['rubber_eraser', 'object_eraser', 'autobeautify', 'grid_snap']);
        if (tools::site_allowed() && !$drawing) {
            $errors['tools'] = get_string('errornotools', 'qtype_sketch');
        }
        return $errors;
    }

    /**
     * The question type.
     *
     * @return string
     */
    public function qtype() {
        return 'sketch';
    }
}
