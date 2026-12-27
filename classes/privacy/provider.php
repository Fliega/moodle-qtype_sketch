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

namespace qtype_sketch\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use qtype_sketch\local\tools;

/**
 * Privacy provider for qtype_sketch.
 *
 * Student drawings are question responses, stored and handled by the question engine. This plugin stores teacher
 * annotation passes: they belong to the teacher who wrote them and describe the student whose attempt they are
 * on, so both are covered. Passes live in the context of the question usage, normally the quiz. The settings an author
 * used last are kept as user preferences and prefill the form of the next new question.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Settings of new questions that are remembered for the author. */
    private const PREFERENCES = ['defaultmark', 'canvaswidth', 'canvasheight', 'bgtemplate', 'ghostprevious'];

    /** @var string Join from annotations to the usage context and the student. */
    private const FROM = "FROM {qtype_sketch_annotations} a
                          JOIN {question_attempts} qa ON qa.id = a.questionattemptid
                          JOIN {question_usages} qu ON qu.id = qa.questionusageid
                          JOIN {question_attempt_steps} s0 ON s0.questionattemptid = qa.id AND s0.sequencenumber = 0";

    /**
     * Stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('qtype_sketch_annotations', [
            'questionattemptid' => 'privacy:metadata:annotations:questionattemptid',
            'userid' => 'privacy:metadata:annotations:userid',
            'drawing' => 'privacy:metadata:annotations:drawing',
            'notes' => 'privacy:metadata:annotations:notes',
            'color' => 'privacy:metadata:annotations:color',
            'timecreated' => 'privacy:metadata:annotations:timecreated',
            'timemodified' => 'privacy:metadata:annotations:timemodified',
        ], 'privacy:metadata:annotations');
        foreach (self::PREFERENCES as $name) {
            $collection->add_user_preference('qtype_sketch_' . $name, 'privacy:preference:' . $name);
        }
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
        return $collection;
    }

    /**
     * Exports the settings the user chose last for new questions.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        foreach (self::PREFERENCES as $name) {
            $value = get_user_preferences('qtype_sketch_' . $name, null, $userid);
            if ($value === null) {
                continue;
            }
            $value = match (true) {
                $name === 'ghostprevious' => transform::yesno((int)$value),
                $name === 'bgtemplate' && in_array($value, tools::TEMPLATES, true) =>
                    get_string('template_' . $value, 'qtype_sketch'),
                default => $value,
            };
            $description = get_string('privacy:preference:' . $name, 'qtype_sketch');
            writer::export_user_preference('qtype_sketch', $name, $value, $description);
        }
    }

    /**
     * Contexts with passes written by the user or on the user's attempts.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT DISTINCT qu.contextid " . self::FROM . " WHERE a.userid = :author OR s0.userid = :student";
        $contextlist->add_from_sql($sql, ['author' => $userid, 'student' => $userid]);
        return $contextlist;
    }

    /**
     * Users in a context: authors and students.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $params = ['contextid' => $userlist->get_context()->id];
        $userlist->add_from_sql('userid', "SELECT a.userid " . self::FROM . " WHERE qu.contextid = :contextid", $params);
        $userlist->add_from_sql('userid', "SELECT s0.userid " . self::FROM . " WHERE qu.contextid = :contextid", $params);
    }

    /**
     * Exports passes the user wrote, and passes on the user's attempts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $rows = $DB->get_records_sql(
                "SELECT a.*, s0.userid AS studentid " . self::FROM .
                " WHERE qu.contextid = :contextid AND (a.userid = :author OR s0.userid = :student) ORDER BY a.id",
                ['contextid' => $context->id, 'author' => $userid, 'student' => $userid]
            );
            if (!$rows) {
                continue;
            }
            $export = [];
            foreach ($rows as $row) {
                $export[] = (object)[
                    'questionattemptid' => $row->questionattemptid,
                    'role' => get_string((int)$row->userid === $userid ? 'privacy:author' : 'privacy:student', 'qtype_sketch'),
                    'notes' => $row->notes,
                    'drawing' => $row->drawing,
                    'color' => $row->color,
                    'timecreated' => transform::datetime($row->timecreated),
                    'timemodified' => transform::datetime($row->timemodified),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path', 'qtype_sketch')],
                (object)['annotations' => $export]
            );
        }
    }

    /**
     * Deletes all passes in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $ids = $DB->get_fieldset_sql(
            "SELECT a.id " . self::FROM . " WHERE qu.contextid = :contextid",
            ['contextid' => $context->id]
        );
        self::delete_ids($ids);
    }

    /**
     * Deletes passes written by the user and passes on the user's attempts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $ids = $DB->get_fieldset_sql(
                "SELECT a.id " . self::FROM .
                " WHERE qu.contextid = :contextid AND (a.userid = :author OR s0.userid = :student)",
                ['contextid' => $context->id, 'author' => $userid, 'student' => $userid]
            );
            self::delete_ids($ids);
        }
    }

    /**
     * Deletes passes of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }
        [$authorsql, $authorparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'au');
        [$studentsql, $studentparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'st');
        $ids = $DB->get_fieldset_sql(
            "SELECT a.id " . self::FROM .
            " WHERE qu.contextid = :contextid AND (a.userid {$authorsql} OR s0.userid {$studentsql})",
            ['contextid' => $userlist->get_context()->id] + $authorparams + $studentparams
        );
        self::delete_ids($ids);
    }

    /**
     * Deletes passes by id.
     *
     * @param array $ids
     */
    private static function delete_ids(array $ids): void {
        global $DB;
        foreach (array_chunk($ids, 500) as $chunk) {
            $DB->delete_records_list('qtype_sketch_annotations', 'id', $chunk);
        }
    }
}
