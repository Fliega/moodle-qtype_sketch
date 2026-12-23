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
 * Site settings of qtype_sketch: which tools teachers may offer, and size limits.
 *
 * @package    qtype_sketch
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $tools = [];
    foreach (\qtype_sketch\local\tools::ALL as $tool) {
        $tools[$tool] = new lang_string('tool_' . $tool, 'qtype_sketch');
    }

    $settings->add(new admin_setting_heading(
        'qtype_sketch/toolsheading',
        new lang_string('settings_tools', 'qtype_sketch'),
        new lang_string('settings_tools_desc', 'qtype_sketch')
    ));
    $settings->add(new admin_setting_configmulticheckbox(
        'qtype_sketch/sitetools',
        new lang_string('sitetools', 'qtype_sketch'),
        new lang_string('sitetools_desc', 'qtype_sketch'),
        array_fill_keys(\qtype_sketch\local\tools::ALL, 1),
        $tools
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_sketch/stamps',
        new lang_string('stamps', 'qtype_sketch'),
        new lang_string('stamps_desc', 'qtype_sketch'),
        \qtype_sketch\local\tools::DEFAULT_STAMPS,
        PARAM_TEXT,
        60
    ));

    $settings->add(new admin_setting_heading(
        'qtype_sketch/limitsheading',
        new lang_string('settings_limits', 'qtype_sketch'),
        new lang_string('settings_limits_desc', 'qtype_sketch')
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_sketch/maxresponsekb',
        new lang_string('maxresponsekb', 'qtype_sketch'),
        new lang_string('maxresponsekb_desc', 'qtype_sketch'),
        512,
        PARAM_INT,
        6
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_sketch/draftinterval',
        new lang_string('draftinterval', 'qtype_sketch'),
        new lang_string('draftinterval_desc', 'qtype_sketch'),
        2,
        [
            0 => new lang_string('draftinterval_off', 'qtype_sketch'),
            1 => format_time(1), 2 => format_time(2), 5 => format_time(5), 10 => format_time(10),
        ]
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_sketch/defaultwidth',
        new lang_string('defaultwidth', 'qtype_sketch'),
        new lang_string('defaultwidth_desc', 'qtype_sketch'),
        900,
        PARAM_INT,
        6
    ));
    $settings->add(new admin_setting_configtext(
        'qtype_sketch/defaultheight',
        new lang_string('defaultheight', 'qtype_sketch'),
        new lang_string('defaultheight_desc', 'qtype_sketch'),
        600,
        PARAM_INT,
        6
    ));
}
