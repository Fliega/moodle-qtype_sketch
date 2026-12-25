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

namespace qtype_sketch\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use qtype_sketch\local\annotations;

/**
 * Creates or updates an annotation pass.
 *
 * Optional values default to null, meaning "leave unchanged". They are never VALUE_OPTIONAL: Moodle passes
 * validated parameters to execute() by position, so a missing optional key would shift later values.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_annotation extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionattemptid' => new external_value(PARAM_INT, 'Question attempt id'),
            'annotationid' => new external_value(PARAM_INT, 'Pass id, 0 for a new pass', VALUE_DEFAULT, 0),
            'drawing' => new external_value(PARAM_RAW, 'Vector model as JSON, null to keep', VALUE_DEFAULT, null, NULL_ALLOWED),
            'notes' => new external_value(PARAM_RAW, 'Notes as plain text, null to keep', VALUE_DEFAULT, null, NULL_ALLOWED),
            'color' => new external_value(PARAM_TEXT, 'Colour #rrggbb, null to keep', VALUE_DEFAULT, null, NULL_ALLOWED),
            'expectedmodified' => new external_value(
                PARAM_INT,
                'Last modification time seen, 0 to skip the check',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Saves the pass.
     *
     * @param int $questionattemptid
     * @param int $annotationid
     * @param string|null $drawing
     * @param string|null $notes
     * @param string|null $color
     * @param int $expectedmodified
     * @return array The saved pass.
     */
    public static function execute(
        int $questionattemptid,
        int $annotationid = 0,
        ?string $drawing = null,
        ?string $notes = null,
        ?string $color = null,
        int $expectedmodified = 0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'questionattemptid' => $questionattemptid, 'annotationid' => $annotationid, 'drawing' => $drawing,
            'notes' => $notes, 'color' => $color, 'expectedmodified' => $expectedmodified,
        ]);
        $attempt = annotations::attempt($params['questionattemptid']);
        $context = \context::instance_by_id($attempt->contextid);
        self::validate_context($context);
        annotations::require_access($attempt, $context);

        $row = annotations::save(
            $attempt,
            $params['annotationid'],
            $params['drawing'],
            $params['notes'],
            $params['color'],
            $params['expectedmodified']
        );
        $rows = array_filter(annotations::list($attempt->id), static fn($r) => (int)$r->id === (int)$row->id);
        return annotations::export(reset($rows), $context);
    }

    /**
     * Result.
     *
     * @return \core_external\external_single_structure
     */
    public static function execute_returns(): \core_external\external_single_structure {
        return annotation_structure::pass();
    }
}
