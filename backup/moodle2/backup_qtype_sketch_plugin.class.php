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
 * Backup of sketch questions.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backs up the options, images and teacher annotation passes of each sketch question.
 *
 * Moodle offers question types a backup hook on the question, not on question attempts. Annotation passes belong
 * to attempts, so they travel with the question: only when user data is included, and only passes on attempts in
 * the course being backed up. Restore reconnects them to the restored attempts once those exist
 * ({@see restore_qtype_sketch_plugin::after_restore_question()}).
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_sketch_plugin extends backup_qtype_plugin {

    /**
     * The question structure.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../qtype', 'sketch');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $sketch = new backup_nested_element('sketch', ['id'], [
            'canvaswidth', 'canvasheight', 'bgtemplate', 'enabledtools', 'ghostprevious',
        ]);
        $wrapper->add_child($sketch);
        $sketch->set_source_table('qtype_sketch_options', ['questionid' => backup::VAR_PARENTID]);

        // A sibling of the options, so duplicate detection on restore only compares the options.
        $annotations = new backup_nested_element('sketch_annotations');
        $annotation = new backup_nested_element('sketch_annotation', ['id'], [
            'questionattemptid', 'userid', 'drawing', 'notes', 'color', 'timecreated', 'timemodified',
        ]);
        $wrapper->add_child($annotations);
        $annotations->add_child($annotation);

        if ($this->get_setting_value('users')) {
            $coursecontext = context_course::instance($this->task->get_courseid());
            $annotation->set_source_sql("
                SELECT a.*
                  FROM {qtype_sketch_annotations} a
                  JOIN {question_attempts} qa ON qa.id = a.questionattemptid
                  JOIN {question_usages} qu ON qu.id = qa.questionusageid
                  JOIN {context} ctx ON ctx.id = qu.contextid
                 WHERE qa.questionid = ?
                   AND (ctx.id = ? OR ctx.path LIKE ?)
              ORDER BY a.id", [
                backup::VAR_PARENTID,
                backup_helper::is_sqlparam($coursecontext->id),
                backup_helper::is_sqlparam($coursecontext->path . '/%'),
            ]);
            $annotation->annotate_ids('user', 'userid');
        }
        return $plugin;
    }

    /**
     * File areas, item id = question id.
     *
     * @return array
     */
    public static function get_qtype_fileareas() {
        return ['bgimage' => 'question_created', 'modelanswer' => 'question_created'];
    }
}
