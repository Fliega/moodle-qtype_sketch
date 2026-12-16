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

use core_external\external_single_structure;
use core_external\external_value;

/**
 * Shared return structure of an annotation pass.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class annotation_structure {

    /**
     * One pass.
     *
     * @return external_single_structure
     */
    public static function pass(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Pass id'),
            'userid' => new external_value(PARAM_INT, 'Author'),
            'fullname' => new external_value(PARAM_TEXT, 'Author name'),
            'color' => new external_value(PARAM_TEXT, 'Colour, #rrggbb'),
            'drawing' => new external_value(PARAM_RAW, 'Validated vector model as JSON'),
            'notes' => new external_value(PARAM_TEXT, 'Notes, plain text'),
            'timecreated' => new external_value(PARAM_INT, 'Created'),
            'timemodified' => new external_value(PARAM_INT, 'Last change'),
            'timestr' => new external_value(PARAM_TEXT, 'Last change, formatted for the current user'),
            'canedit' => new external_value(PARAM_BOOL, 'Whether the current user may edit it'),
            'candelete' => new external_value(PARAM_BOOL, 'Whether the current user may delete it'),
        ]);
    }
}
