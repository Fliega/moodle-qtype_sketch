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

namespace qtype_sketch\task;

/**
 * Removes annotation passes whose question attempt was deleted.
 *
 * Quiz attempts, quizzes and courses can be deleted without telling question types, so passes can be left
 * without an attempt. This task removes them in batches and logs one event per run.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_annotations extends \core\task\scheduled_task {

    /** @var int Rows per batch. */
    private const BATCH = 500;

    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskcleanup', 'qtype_sketch');
    }

    /**
     * Deletes orphaned passes.
     */
    public function execute() {
        global $DB;
        $sql = "SELECT a.id
                  FROM {qtype_sketch_annotations} a
             LEFT JOIN {question_attempts} qa ON qa.id = a.questionattemptid
                 WHERE qa.id IS NULL";
        $total = 0;
        do {
            $ids = array_keys($DB->get_records_sql($sql, [], 0, self::BATCH));
            if ($ids) {
                $DB->delete_records_list('qtype_sketch_annotations', 'id', $ids);
                $total += count($ids);
            }
        } while (count($ids) === self::BATCH);

        if ($total) {
            \qtype_sketch\event\annotations_purged::create([
                'context' => \context_system::instance(),
                'userid' => 0,
                'other' => ['count' => $total, 'automatic' => true],
            ])->trigger();
        }
        mtrace("qtype_sketch: removed {$total} annotation passes without a question attempt.");
    }
}
