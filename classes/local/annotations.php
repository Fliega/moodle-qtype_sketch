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

namespace qtype_sketch\local;

use qtype_sketch\event\annotation_created;
use qtype_sketch\event\annotation_deleted;
use qtype_sketch\event\annotation_updated;

/**
 * Teacher annotation passes: loading, permissions and changes.
 *
 * Each pass is its own row, owned by one teacher, so several graders can work on the same attempt at once. A
 * teacher edits only their own passes; deleting another teacher's pass needs qtype/sketch:deleteanyannotation.
 * Updates carry the last known modification time, so two tabs never silently overwrite each other.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class annotations {
    /** @var string[] Question states in which an attempt is still being answered. */
    private const ACTIVE_STATES = ['todo', 'invalid', 'complete', 'unprocessed'];

    /** @var string[] Badge colours handed out to new passes, in order. */
    public const COLOURS = ['#d93025', '#188038', '#e37400', '#8430ce', '#1967d2', '#c5221f'];

    /** @var int Maximum length of notes in characters. */
    public const MAX_NOTES = 5000;

    /**
     * Facts about a question attempt needed for every check.
     *
     * @param int $questionattemptid
     * @return \stdClass id, questionid, qtype, contextid, studentid, state
     * @throws \moodle_exception When the attempt does not exist or is not a sketch question.
     */
    public static function attempt(int $questionattemptid): \stdClass {
        global $DB;
        $sql = "SELECT qa.id, qa.questionid, q.qtype, qu.contextid,
                       (SELECT s0.userid FROM {question_attempt_steps} s0
                         WHERE s0.questionattemptid = qa.id AND s0.sequencenumber = 0) AS studentid,
                       (SELECT sl.state FROM {question_attempt_steps} sl
                         WHERE sl.questionattemptid = qa.id
                           AND sl.sequencenumber = (SELECT MAX(sm.sequencenumber) FROM {question_attempt_steps} sm
                                                     WHERE sm.questionattemptid = qa.id)) AS state
                  FROM {question_attempts} qa
                  JOIN {question_usages} qu ON qu.id = qa.questionusageid
                  JOIN {question} q ON q.id = qa.questionid
                 WHERE qa.id = :id";
        $attempt = $DB->get_record_sql($sql, ['id' => $questionattemptid]);
        if (!$attempt || $attempt->qtype !== 'sketch') {
            throw new \moodle_exception('errornoattempt', 'qtype_sketch');
        }
        // Database drivers return strings; this file uses strict types, so cast once here for every caller.
        $attempt->id = (int)$attempt->id;
        $attempt->questionid = (int)$attempt->questionid;
        $attempt->studentid = (int)$attempt->studentid;
        $attempt->contextid = (int)$attempt->contextid;
        $attempt->state = (string)$attempt->state;
        return $attempt;
    }

    /**
     * Require that the user may see and annotate an attempt.
     *
     * As in the quiz, teachers of an activity with separate groups need a group in common with the student, unless they
     * may access all groups.
     *
     * @param \stdClass $attempt From {@see self::attempt()}.
     * @param \context $context Context of the attempt.
     * @throws \moodle_exception When the user has no access.
     */
    public static function require_access(\stdClass $attempt, \context $context): void {
        global $USER;
        require_capability('qtype/sketch:annotate', $context);
        if (
            !($context instanceof \context_module) || $attempt->studentid === (int)$USER->id
                || has_capability('moodle/site:accessallgroups', $context)
        ) {
            return;
        }
        $cm = get_coursemodule_from_id('', $context->instanceid, 0, false, MUST_EXIST);
        if ((int)groups_get_activity_groupmode($cm) !== SEPARATEGROUPS) {
            return;
        }
        $studentgroups = groups_get_all_groups($cm->course, $attempt->studentid, $cm->groupingid);
        if (!array_intersect_key(groups_get_activity_allowed_groups($cm), $studentgroups)) {
            throw new \moodle_exception('errornogroupaccess', 'qtype_sketch');
        }
    }

    /**
     * Whether the attempt is finished, so teachers may annotate it.
     *
     * @param \stdClass $attempt From {@see self::attempt()}.
     * @return bool
     */
    public static function is_finished(\stdClass $attempt): bool {
        return !in_array((string)$attempt->state, self::ACTIVE_STATES, true);
    }

    /**
     * All passes on an attempt, oldest first, with author names.
     *
     * @param int $questionattemptid
     * @return \stdClass[]
     */
    public static function list(int $questionattemptid): array {
        global $DB;
        $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT a.*, {$userfields}
                  FROM {qtype_sketch_annotations} a
             LEFT JOIN {user} u ON u.id = a.userid
                 WHERE a.questionattemptid = :qaid
              ORDER BY a.timecreated, a.id";
        return array_values($DB->get_records_sql($sql, ['qaid' => $questionattemptid]));
    }

    /**
     * Data for the grading panel and the web service.
     *
     * @param \stdClass $row Row from {@see self::list()}.
     * @param \context $context
     * @return array
     */
    public static function export(\stdClass $row, \context $context): array {
        global $USER;
        $own = (int)$row->userid === (int)$USER->id;
        return [
            'id' => (int)$row->id,
            'userid' => (int)$row->userid,
            'fullname' => $row->firstname !== null ? fullname($row) : get_string('deleteduser', 'qtype_sketch'),
            'color' => model::colour($row->color),
            'drawing' => model::parse($row->drawing, model::ANNOTATION_KINDS, tools::read_bytes())->to_json(),
            'notes' => (string)$row->notes,
            'timecreated' => (int)$row->timecreated,
            'timemodified' => (int)$row->timemodified,
            'timestr' => userdate((int)$row->timemodified, get_string('strftimedatetimeshort', 'core_langconfig')),
            'canedit' => $own && has_capability('qtype/sketch:annotate', $context),
            'candelete' => ($own && has_capability('qtype/sketch:annotate', $context))
                || has_capability('qtype/sketch:deleteanyannotation', $context),
        ];
    }

    /**
     * Creates or updates a pass.
     *
     * @param \stdClass $attempt From {@see self::attempt()}.
     * @param int $annotationid 0 creates a new pass.
     * @param string|null $drawing JSON; null leaves it unchanged.
     * @param string|null $notes Null leaves them unchanged.
     * @param string|null $colour Null leaves it unchanged.
     * @param int $expectedmodified The last modification time the caller saw; 0 skips the check.
     * @return \stdClass The saved row.
     * @throws \moodle_exception On a missing pass, someone else's pass, or a concurrent change.
     */
    public static function save(
        \stdClass $attempt,
        int $annotationid,
        ?string $drawing,
        ?string $notes,
        ?string $colour,
        int $expectedmodified = 0
    ): \stdClass {
        global $DB, $USER;
        if (!self::is_finished($attempt)) {
            throw new \moodle_exception('errornotfinished', 'qtype_sketch');
        }
        $now = time();
        if ($drawing !== null) {
            if (strlen($drawing) > tools::max_bytes()) {
                throw new \moodle_exception('toolarge', 'qtype_sketch');
            }
            $drawing = model::parse($drawing, model::ANNOTATION_KINDS)->to_json();
        }
        if ($notes !== null) {
            // Plain text, escaped wherever it is shown: PARAM_TEXT would cut or refuse notes such as "n<30".
            $notes = \core_text::substr(trim(clean_param($notes, PARAM_RAW)), 0, self::MAX_NOTES);
        }
        if ($colour !== null) {
            $colour = model::colour($colour);
        }

        if ($annotationid === 0) {
            $count = $DB->count_records('qtype_sketch_annotations', ['questionattemptid' => $attempt->id]);
            $row = (object)[
                'questionattemptid' => $attempt->id,
                'userid' => (int)$USER->id,
                'drawing' => $drawing ?? model::empty()->to_json(),
                'notes' => $notes ?? '',
                'color' => $colour ?? self::COLOURS[$count % count(self::COLOURS)],
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $row->id = $DB->insert_record('qtype_sketch_annotations', $row);
            annotation_created::create_from_row($row, $attempt)->trigger();
            return $row;
        }

        $row = $DB->get_record('qtype_sketch_annotations', ['id' => $annotationid, 'questionattemptid' => $attempt->id]);
        if (!$row) {
            throw new \moodle_exception('errornoannotation', 'qtype_sketch');
        }
        if ((int)$row->userid !== (int)$USER->id) {
            throw new \moodle_exception('errornotowner', 'qtype_sketch');
        }
        $changed = [];
        foreach (['drawing' => $drawing, 'notes' => $notes, 'color' => $colour] as $field => $value) {
            if ($value !== null && $value !== (string)$row->$field) {
                $row->$field = $value;
                $changed[] = $field;
            }
        }
        // A repeated request, whose first answer was lost on the way, names the whole pass and finds it stored already.
        $repeated = !$changed && $drawing !== null && $notes !== null;
        if (!$repeated && $expectedmodified && (int)$row->timemodified !== $expectedmodified) {
            throw new \moodle_exception('errorconflict', 'qtype_sketch');
        }
        if (!$changed) {
            return $row;
        }
        // Keep timemodified strictly increasing, so the concurrency check also works within one second.
        $row->timemodified = max($now, (int)$row->timemodified + 1);
        $DB->update_record('qtype_sketch_annotations', $row);
        annotation_updated::create_from_row($row, $attempt, $changed)->trigger();
        return $row;
    }

    /**
     * Deletes a pass.
     *
     * @param \stdClass $row The pass.
     * @param \stdClass $attempt From {@see self::attempt()}.
     * @param \context $context
     * @throws \required_capability_exception When the user may not delete it.
     */
    public static function delete(\stdClass $row, \stdClass $attempt, \context $context): void {
        global $DB, $USER;
        if ((int)$row->userid !== (int)$USER->id || !has_capability('qtype/sketch:annotate', $context)) {
            require_capability('qtype/sketch:deleteanyannotation', $context);
        }
        $DB->delete_records('qtype_sketch_annotations', ['id' => $row->id]);
        $event = annotation_deleted::create_from_row($row, $attempt);
        $event->add_record_snapshot('qtype_sketch_annotations', $row);
        $event->trigger();
    }
}
