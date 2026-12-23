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
 * Web services of qtype_sketch. AJAX only: the grading panel is their only consumer.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_sketch_get_annotations' => [
        'classname' => \qtype_sketch\external\get_annotations::class,
        'description' => 'Lists the annotation passes on a sketch question attempt.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qtype/sketch:annotate',
    ],
    'qtype_sketch_save_annotation' => [
        'classname' => \qtype_sketch\external\save_annotation::class,
        'description' => 'Creates or updates an annotation pass.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qtype/sketch:annotate',
    ],
    'qtype_sketch_delete_annotation' => [
        'classname' => \qtype_sketch\external\delete_annotation::class,
        'description' => 'Deletes an annotation pass.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'qtype/sketch:annotate',
    ],
];
