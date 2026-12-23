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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_sketch\local\annotations;

/**
 * Lists the annotation passes on a question attempt, so graders see each other's work without reloading.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_annotations extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'questionattemptid' => new external_value(PARAM_INT, 'Question attempt id'),
        ]);
    }

    /**
     * Lists the passes.
     *
     * @param int $questionattemptid
     * @return array
     */
    public static function execute(int $questionattemptid): array {
        ['questionattemptid' => $questionattemptid] = self::validate_parameters(
            self::execute_parameters(),
            ['questionattemptid' => $questionattemptid]
        );
        $attempt = annotations::attempt($questionattemptid);
        $context = \context::instance_by_id($attempt->contextid);
        self::validate_context($context);
        annotations::require_access($attempt, $context);
        $passes = array_map(static fn($row) => annotations::export($row, $context), annotations::list($questionattemptid));
        return ['passes' => $passes, 'finished' => annotations::is_finished($attempt)];
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'passes' => new external_multiple_structure(annotation_structure::pass()),
            'finished' => new external_value(PARAM_BOOL, 'Whether the attempt is finished and can be annotated'),
        ]);
    }
}
