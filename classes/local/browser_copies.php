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
        $open[$key] = ['usageid' => $qa->get_usage_id(), 'slot' => $qa->get_slot(), 'stepid' => null];
        $SESSION->qtype_sketch_open = array_slice($open, -self::MAX, null, true);
    }

    /**
     * Name the drawings that were stored since the last page.
     *
     * @return array[] List of ['key' => string, 'hash' => string].
     */
    public static function arrived(): array {
        global $DB, $SESSION;
        $arrived = [];
        foreach ($SESSION->qtype_sketch_open ?? [] as $key => $open) {
            if ($open['stepid'] === null) {
                // This is still the page with the drawing.
                $SESSION->qtype_sketch_open[$key]['stepid'] = 0;
                continue;
            }
            // The step of an autosave has a negative number.
            $rows = $DB->get_records_sql(
                "SELECT s.id, d.value
                   FROM {question_attempts} qa
                   JOIN {question_attempt_steps} s ON s.questionattemptid = qa.id
                   JOIN {question_attempt_step_data} d ON d.attemptstepid = s.id AND d.name = :name
                  WHERE qa.questionusageid = :usageid AND qa.slot = :slot
               ORDER BY ABS(s.sequencenumber) DESC, s.id DESC",
                ['name' => 'answer', 'usageid' => $open['usageid'], 'slot' => $open['slot']],
                0,
                1
            );
            $row = reset($rows);
            if ($row && (int)$row->id !== $open['stepid']) {
                $arrived[] = ['key' => $key, 'hash' => self::hash((string)$row->value)];
                $SESSION->qtype_sketch_open[$key]['stepid'] = (int)$row->id;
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
