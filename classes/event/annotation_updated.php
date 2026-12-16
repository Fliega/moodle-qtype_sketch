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
 * A teacher changed the drawing, notes or colour of an annotation pass.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annotation_updated extends annotation_base {

    /**
     * Init.
     */
    protected function init() {
        parent::init();
        $this->data['crud'] = 'u';
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventannotationupdated', 'qtype_sketch');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        $student = $this->relateduserid ? " of the user with id '{$this->relateduserid}'" : '';
        return "The user with id '{$this->userid}' updated annotation pass '{$this->objectid}' on question attempt " .
            "'{$this->other['questionattemptid']}'{$student}" .
            (isset($this->other['changed']) ? " ({$this->other['changed']})." : '.');
    }
}
