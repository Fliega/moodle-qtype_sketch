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

namespace qtype_sketch\event;

/**
 * Shared behaviour of annotation events.
 *
 * Logged in the context of the question usage (normally the quiz), with the student as related user, so the
 * quiz logs and the student's activity show who marked up which drawing and when. Notes and drawings are not
 * copied into the log; only ids and the names of changed fields.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class annotation_base extends \core\event\base {

    /**
     * Builds the event from an annotation row.
     *
     * @param \stdClass $row
     * @param \stdClass $attempt From \qtype_sketch\local\annotations::attempt().
     * @param string[] $changed Changed fields, for updates.
     * @return static
     */
    public static function create_from_row(\stdClass $row, \stdClass $attempt, array $changed = []): static {
        $other = ['questionattemptid' => (int)$attempt->id, 'questionid' => (int)$attempt->questionid];
        if ($changed) {
            $other['changed'] = implode(',', $changed);
        }
        $data = [
            'context' => \context::instance_by_id((int)$attempt->contextid),
            'objectid' => (int)$row->id,
            'other' => $other,
        ];
        if (!empty($attempt->studentid)) {
            $data['relateduserid'] = (int)$attempt->studentid;
        }
        return static::create($data);
    }

    /**
     * Common settings.
     */
    protected function init() {
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'qtype_sketch_annotations';
    }

    /**
     * Requires the attempt id.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['questionattemptid'])) {
            throw new \coding_exception('The \'questionattemptid\' value must be set in other.');
        }
    }

    /**
     * Annotations are not part of backups, so their ids do not map.
     *
     * @return int|array
     */
    public static function get_objectid_mapping() {
        return \core\event\base::NOT_MAPPED;
    }

    /**
     * Question attempts and questions are restored by core.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return [
            'questionattemptid' => ['db' => 'question_attempts', 'restore' => 'question_attempt'],
            'questionid' => ['db' => 'question', 'restore' => 'question'],
        ];
    }
}
