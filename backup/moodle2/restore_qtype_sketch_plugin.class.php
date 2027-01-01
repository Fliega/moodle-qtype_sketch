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
 * Restore of sketch questions.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_sketch\local\tools;

/**
 * Restores the options of sketch questions and the annotation passes on their attempts.
 *
 * Questions are restored before the activities that hold their attempts, so annotation passes cannot be inserted
 * when they are read. They are parked in the restore's id table and attached in the after-restore phase, which
 * runs once every attempt is restored and while the id mappings still exist.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_sketch_plugin extends restore_qtype_plugin {
    /** @var string Item name under which passes wait for their attempts. */
    private const PENDING = 'qtype_sketch_pending_annotation';

    /**
     * Paths.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('sketch', $this->get_pathfor('/sketch')),
            new restore_path_element('sketch_annotation', $this->get_pathfor('/sketch_annotations/sketch_annotation')),
        ];
    }

    /**
     * Restores the options when the question was created by this restore.
     *
     * @param array $data
     */
    public function process_sketch($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        if (!$this->get_mappingid('question_created', $this->get_old_parentid('question'))) {
            return;
        }
        // A restore from the command line has not loaded the question type yet.
        $qtype = question_bank::get_qtype('sketch');
        $defaults = $qtype::default_options();
        $record = (object)[
            'questionid' => $this->get_new_parentid('question'),
            'canvaswidth' => $qtype::clamp_size((int)($data->canvaswidth ?? $defaults->canvaswidth)),
            'canvasheight' => $qtype::clamp_size((int)($data->canvasheight ?? $defaults->canvasheight)),
            'bgtemplate' => in_array($data->bgtemplate ?? '', tools::TEMPLATES, true) ? $data->bgtemplate : 'blank',
            'enabledtools' => implode(',', tools::normalise($data->enabledtools ?? $defaults->enabledtools)),
            'ghostprevious' => (int)($data->ghostprevious ?? 1),
        ];
        $newid = $DB->insert_record('qtype_sketch_options', $record);
        $this->set_mapping('qtype_sketch', $oldid, $newid);
    }

    /**
     * Parks an annotation pass until its attempt has been restored.
     *
     * Kept whether the question was created or matched to an existing one: restored attempts use either.
     *
     * @param array $data
     */
    public function process_sketch_annotation($data) {
        if (!$this->task->get_setting_value('users')) {
            return;
        }
        restore_dbops::set_backup_ids_record($this->get_restoreid(), self::PENDING, (int)$data['id'], 0, null, $data);
    }

    /**
     * Attaches parked passes to the restored attempts, with authors mapped to restored or existing users.
     *
     * Passes whose attempt or author is not part of this restore are skipped: attaching them elsewhere, or to the
     * wrong person, would be worse than leaving them out.
     */
    public function after_restore_question() {
        global $DB;
        $restoreid = $this->get_restoreid();
        $ids = $DB->get_fieldset_select('backup_ids_temp', 'itemid', 'backupid = ? AND itemname = ?', [$restoreid, self::PENDING]);
        foreach ($ids as $oldid) {
            $record = restore_dbops::get_backup_ids_record($restoreid, self::PENDING, $oldid);
            $data = (object)($record->info ?? []);
            $attemptid = $this->get_mappingid('question_attempt', (int)($data->questionattemptid ?? 0));
            $userid = $this->get_mappingid('user', (int)($data->userid ?? 0));
            if (!$attemptid || !$userid) {
                continue;
            }
            $DB->insert_record('qtype_sketch_annotations', (object)[
                'questionattemptid' => $attemptid,
                'userid' => $userid,
                'drawing' => \qtype_sketch\local\model::parse(
                    (string)($data->drawing ?? ''),
                    \qtype_sketch\local\model::ANNOTATION_KINDS,
                    tools::read_bytes()
                )->to_json(),
                'notes' => (string)($data->notes ?? ''),
                'color' => \qtype_sketch\local\model::colour($data->color ?? null),
                'timecreated' => (int)($data->timecreated ?? 0),
                'timemodified' => (int)($data->timemodified ?? 0),
            ]);
            // Several questions can share one restore; each pass is attached once.
            $DB->delete_records('backup_ids_temp', ['backupid' => $restoreid, 'itemname' => self::PENDING, 'itemid' => $oldid]);
        }
    }
}
