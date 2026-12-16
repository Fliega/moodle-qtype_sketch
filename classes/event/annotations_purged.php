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
 * Annotation passes whose question attempts no longer exist were removed by the cleanup task.
 *
 * Logged in the system context with user 0 because the attempts, and often their quiz, are already gone and no
 * person did it.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annotations_purged extends \core\event\base {

    /**
     * Init.
     */
    protected function init() {
        $this->data['crud'] = 'd';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventannotationspurged', 'qtype_sketch');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        return "Automatic cleanup removed {$this->other['count']} annotation passes whose question attempts were deleted.";
    }

    /**
     * Requires the count.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['count'])) {
            throw new \coding_exception('The \'count\' value must be set in other.');
        }
    }

    /**
     * Nothing to map.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
