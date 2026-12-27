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

namespace qtype_sketch\local;

use core\hook\output\before_footer_html_generation;

/**
 * Tells the browser which drawings have arrived, so that it deletes its own copies of them.
 *
 * The copy in the browser must stay until the server has the drawing, and that is only known on the next page. This page can
 * be any page of the site, so the open drawings are remembered in the session.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class browser_copies {
    /** @var int Drawings to remember, for example a quiz with several of them on one page. */
    private const MAX = 50;

    /** @var int Seconds for which a copy is of use, the same as in the module qtype_sketch/drafts. */
    private const LIFETIME = DAYSECS;

    /**
     * Remember that the browser may keep a copy of a drawing.
     *
     * @param string $key Name of the copy.
     * @param \question_attempt $qa
     */
    public static function remember(string $key, \question_attempt $qa): void {
        global $SESSION;
        $open = $SESSION->qtype_sketch_open ?? [];
        unset($open[$key]);
        $open[$key] = ['usageid' => $qa->get_usage_id(), 'slot' => $qa->get_slot(), 'stepid' => null, 'time' => time()];
        $SESSION->qtype_sketch_open = array_slice($open, -self::MAX, null, true);
    }

    /**
     * Name the drawings that were stored since the last page.
     *
     * A drawing is forgotten when its question is finished or gone, or when the browser drops the copy anyway.
     *
     * @return array[] List of ['key' => string, 'hash' => string].
     */
    public static function arrived(): array {
        global $SESSION;
        $open = $SESSION->qtype_sketch_open ?? [];
        $waiting = [];
        foreach ($open as $key => $drawing) {
            if ($drawing['time'] < time() - self::LIFETIME) {
                unset($open[$key]);
            } else if ($drawing['stepid'] === null) {
                // This is still the page with the drawing.
                $open[$key]['stepid'] = 0;
            } else {
                $waiting[$key] = $drawing;
            }
        }
        $stored = [];
        $latest = self::latest($waiting);
        foreach ($waiting as $key => $drawing) {
            $found = $latest[$drawing['usageid'] . ':' . $drawing['slot']] ?? null;
            $stepid = (int)($found->stepid ?? 0);
            if ($stepid && $stepid !== $drawing['stepid']) {
                $stored[$key] = $stepid;
                $open[$key]['stepid'] = $stepid;
            }
            if (!$found || \question_state::get($found->state)->is_finished()) {
                unset($open[$key]);
            }
        }
        $SESSION->qtype_sketch_open = $open;
        return self::named($stored);
    }

    /**
     * State of the questions and number of the step with the latest answer. The answers can be large, so they are not read here.
     *
     * @param array[] $drawings
     * @return \stdClass[] By "usage:slot".
     */
    private static function latest(array $drawings): array {
        global $DB;
        if (!$drawings) {
            return [];
        }
        [$usages, $params] = $DB->get_in_or_equal(array_unique(array_column($drawings, 'usageid')), SQL_PARAMS_NAMED, 'u');
        [$slots, $slotparams] = $DB->get_in_or_equal(array_unique(array_column($drawings, 'slot')), SQL_PARAMS_NAMED, 's');
        // The step of an autosave has a negative number.
        $rows = $DB->get_records_sql(
            "SELECT s.id, s.state, s.sequencenumber, qa.questionusageid, qa.slot, d.id AS answerid
               FROM {question_attempts} qa
               JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
          LEFT JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id AND d.name = :name
              WHERE qa.questionusageid $usages AND qa.slot $slots
           ORDER BY ABS(s.sequencenumber), s.id",
            ['name' => 'answer'] + $params + $slotparams
        );
        $latest = [];
        foreach ($rows as $row) {
            $found = $latest[$row->questionusageid . ':' . $row->slot] ??= (object)['stepid' => 0, 'state' => $row->state];
            if ($row->sequencenumber >= 0) {
                $found->state = $row->state;
            }
            if ($row->answerid) {
                $found->stepid = $row->id;
            }
        }
        return $latest;
    }

    /**
     * The drawings of some steps, as the browser needs them.
     *
     * @param int[] $steps Number of the step by name of the copy.
     * @return array[]
     */
    private static function named(array $steps): array {
        global $DB;
        if (!$steps) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($steps, SQL_PARAMS_NAMED);
        $values = $DB->get_records_select_menu(
            'question_attempt_step_data',
            "name = :name AND attemptstepid $in",
            ['name' => 'answer'] + $params,
            '',
            'attemptstepid, value'
        );
        $arrived = [];
        foreach ($steps as $key => $stepid) {
            if (isset($values[$stepid])) {
                $arrived[] = ['key' => $key, 'hash' => self::hash((string)$values[$stepid])];
            }
        }
        return $arrived;
    }

    /**
     * Short hash of a text, the same as in the module qtype_sketch/drafts.
     *
     * @param string $text
     * @return string
     */
    public static function hash(string $text): string {
        $hash = 0x811c9dc5;
        foreach (unpack('v*', mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) as $unit) {
            $hash = (($hash ^ $unit) * 0x01000193) & 0xffffffff;
        }
        return base_convert((string)$hash, 10, 36);
    }

    /**
     * At the end of a page.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $PAGE, $SESSION;
        if (empty($SESSION->qtype_sketch_open) || during_initial_install()) {
            return;
        }
        if ($arrived = self::arrived()) {
            $PAGE->requires->js_call_amd('qtype_sketch/drafts', 'clean', [$arrived]);
        }
    }
}
