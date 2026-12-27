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
 * Question type class for qtype_sketch.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_sketch\local\tools;

/**
 * The sketch question type: a manually graded vector drawing.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_sketch extends question_type {
    /** @var string[] File areas of the question, item id = question id. */
    public const FILEAREAS = ['bgimage', 'modelanswer'];

    /**
     * Drawings are marked by a teacher.
     *
     * @return bool
     */
    public function is_manual_graded() {
        return true;
    }

    /**
     * Default options for a question that has none (for example a broken import).
     *
     * @return stdClass
     */
    public static function default_options(): stdClass {
        $width = (int)get_config('qtype_sketch', 'defaultwidth');
        $height = (int)get_config('qtype_sketch', 'defaultheight');
        return (object)[
            'canvaswidth' => self::clamp_size($width ?: 900),
            'canvasheight' => self::clamp_size($height ?: 600),
            'bgtemplate' => 'blank',
            'enabledtools' => implode(',', tools::ALL),
            'ghostprevious' => 1,
        ];
    }

    /**
     * Keeps a canvas size within 200 to 4000 px.
     *
     * @param int $size
     * @return int
     */
    public static function clamp_size(int $size): int {
        return max(200, min(4000, $size));
    }

    /**
     * Loads the options.
     *
     * @param stdClass $question
     * @return bool
     */
    public function get_question_options($question) {
        global $DB;
        $question->options = $DB->get_record('qtype_sketch_options', ['questionid' => $question->id]) ?: self::default_options();
        return parent::get_question_options($question);
    }

    /**
     * Remembers the last settings as defaults for the next new question.
     *
     * @param stdClass $fromform
     */
    public function save_defaults_for_new_questions(stdClass $fromform): void {
        parent::save_defaults_for_new_questions($fromform);
        $this->set_default_value('canvaswidth', $fromform->canvaswidth);
        $this->set_default_value('canvasheight', $fromform->canvasheight);
        $this->set_default_value('bgtemplate', $fromform->bgtemplate);
        $this->set_default_value('ghostprevious', $fromform->ghostprevious);
    }

    /**
     * Saves options and files.
     *
     * Tools the site currently hides are not on the form; the teacher's earlier choice for them is kept, so they
     * come back if the admin allows them again.
     *
     * @param stdClass $formdata
     * @return void
     */
    public function save_question_options($formdata) {
        global $DB;
        $options = $DB->get_record('qtype_sketch_options', ['questionid' => $formdata->id]);
        if (!$options) {
            $options = (object)['questionid' => $formdata->id, 'enabledtools' => implode(',', tools::ALL)];
            $options->id = $DB->insert_record('qtype_sketch_options', $options);
        }

        if (isset($formdata->tools) && is_array($formdata->tools)) {
            $checked = array_keys(array_filter($formdata->tools));
            // Editing makes a new version, which has no options yet: the earlier choice is that of the version before.
            $before = empty($formdata->oldparent) ? false
                : $DB->get_field('qtype_sketch_options', 'enabledtools', ['questionid' => $formdata->oldparent]);
            $hidden = array_diff(tools::normalise($before === false ? $options->enabledtools : $before), tools::site_allowed());
            $options->enabledtools = implode(',', tools::normalise(array_merge($checked, $hidden)));
        } else if (isset($formdata->enabledtools)) {
            $options->enabledtools = implode(',', tools::normalise($formdata->enabledtools));
        }
        $options->canvaswidth = self::clamp_size((int)($formdata->canvaswidth ?? 900));
        $options->canvasheight = self::clamp_size((int)($formdata->canvasheight ?? 600));
        $options->bgtemplate = in_array($formdata->bgtemplate ?? '', tools::TEMPLATES, true) ? $formdata->bgtemplate : 'blank';
        $options->ghostprevious = empty($formdata->ghostprevious) ? 0 : 1;
        $DB->update_record('qtype_sketch_options', $options);

        $context = $formdata->context;
        foreach (self::FILEAREAS as $area) {
            if (isset($formdata->$area)) {
                file_save_draft_area_files(
                    $formdata->$area,
                    $context->id,
                    'qtype_sketch',
                    $area,
                    $formdata->id,
                    self::file_options()
                );
            }
        }
    }

    /**
     * File manager options for the background and model images.
     *
     * @return array
     */
    public static function file_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 1, 'accepted_types' => ['web_image'], 'maxbytes' => 0];
    }

    /**
     * Copies the options into the question definition.
     *
     * @param question_definition $question
     * @param stdClass $questiondata
     */
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $options = $questiondata->options ?? self::default_options();
        $question->canvaswidth = self::clamp_size((int)$options->canvaswidth);
        $question->canvasheight = self::clamp_size((int)$options->canvasheight);
        $question->bgtemplate = in_array($options->bgtemplate, tools::TEMPLATES, true) ? $options->bgtemplate : 'blank';
        $question->enabledtools = (string)$options->enabledtools;
        $question->ghostprevious = (int)$options->ghostprevious;
    }

    /**
     * Deletes the options; core deletes the question and its files.
     *
     * @param int $questionid
     * @param int $contextid
     */
    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records('qtype_sketch_options', ['questionid' => $questionid]);
        parent::delete_question($questionid, $contextid);
    }

    /**
     * Moves the question's files with it.
     *
     * @param int $questionid
     * @param int $oldcontextid
     * @param int $newcontextid
     */
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $fs = get_file_storage();
        foreach (self::FILEAREAS as $area) {
            $fs->move_area_files_to_new_context($oldcontextid, $newcontextid, 'qtype_sketch', $area, $questionid);
        }
    }

    /**
     * Deletes the question's files.
     *
     * @param int $questionid
     * @param int $contextid
     */
    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        $fs = get_file_storage();
        foreach (self::FILEAREAS as $area) {
            $fs->delete_area_files($contextid, 'qtype_sketch', $area, $questionid);
        }
    }

    /**
     * Drawings have no automatic right answer.
     *
     * @param stdClass $questiondata
     * @return array
     */
    public function get_possible_responses($questiondata) {
        return [];
    }

    /**
     * Exports the options and images to Moodle XML.
     *
     * @param stdClass $question
     * @param qformat_xml $format
     * @param mixed $extra
     * @return string
     */
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $options = $question->options;
        $fs = get_file_storage();
        $xml = '    <canvaswidth>' . (int)$options->canvaswidth . "</canvaswidth>\n" .
            '    <canvasheight>' . (int)$options->canvasheight . "</canvasheight>\n" .
            '    <bgtemplate>' . $format->xml_escape($options->bgtemplate) . "</bgtemplate>\n" .
            '    <enabledtools>' . $format->xml_escape($options->enabledtools) . "</enabledtools>\n" .
            '    <ghostprevious>' . (int)$options->ghostprevious . "</ghostprevious>\n";
        foreach (self::FILEAREAS as $area) {
            $files = $fs->get_area_files($question->contextid, 'qtype_sketch', $area, $question->id, 'id', false);
            $xml .= "    <{$area}>\n" . $format->write_files($files) . "    </{$area}>\n";
        }
        return $xml;
    }

    /**
     * Imports from Moodle XML.
     *
     * @param array $data
     * @param stdClass $question
     * @param qformat_xml $format
     * @param mixed $extra
     * @return stdClass|false
     */
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (!isset($data['@']['type']) || $data['@']['type'] !== 'sketch') {
            return false;
        }
        $question = $format->import_headers($data);
        $question->qtype = 'sketch';
        $defaults = self::default_options();
        $question->canvaswidth = (int)$format->getpath($data, ['#', 'canvaswidth', 0, '#'], $defaults->canvaswidth);
        $question->canvasheight = (int)$format->getpath($data, ['#', 'canvasheight', 0, '#'], $defaults->canvasheight);
        $question->bgtemplate = $format->getpath($data, ['#', 'bgtemplate', 0, '#'], 'blank');
        $question->enabledtools = $format->getpath($data, ['#', 'enabledtools', 0, '#'], $defaults->enabledtools);
        $question->ghostprevious = (int)$format->getpath($data, ['#', 'ghostprevious', 0, '#'], 1);
        foreach (self::FILEAREAS as $area) {
            $files = $format->getpath($data, ['#', $area, 0, '#', 'file'], []);
            $question->$area = $format->import_files_as_draft($files);
        }
        return $question;
    }
}
