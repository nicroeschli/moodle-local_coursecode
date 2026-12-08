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
 * Settings of local_coursecode.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_coursecode', get_string('pluginname', 'local_coursecode'));
    $settings->add(new admin_setting_configtext(
        'local_coursecode/coursesdir',
        get_string('coursesdir', 'local_coursecode'),
        get_string('coursesdir_desc', 'local_coursecode'),
        '',
        PARAM_PATH
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_coursecode/coursenav',
        get_string('coursenav', 'local_coursecode'),
        get_string('coursenav_desc', 'local_coursecode'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'local_coursecode/healthstalemonths',
        get_string('healthstalemonths', 'local_coursecode'),
        get_string('healthstalemonths_desc', 'local_coursecode'),
        12,
        PARAM_INT
    ));
    $settings->add(new admin_setting_configtextarea(
        'local_coursecode/healthlinkskip',
        get_string('healthlinkskip', 'local_coursecode'),
        get_string('healthlinkskip_desc', 'local_coursecode'),
        '',
        PARAM_RAW
    ));
    // Change requests: where an accepted request goes (the token is never a setting: only an environment variable).
    $settings->add(new admin_setting_heading(
        'local_coursecode/changeheading',
        get_string('changeheading', 'local_coursecode'),
        get_string('changeheading_desc', 'local_coursecode')
    ));
    foreach (
        [
            ['changerepo', '', PARAM_RAW_TRIMMED], ['changebase', 'main', PARAM_RAW_TRIMMED], ['changepath', 'courses', PARAM_PATH],
            ['changebranchprefix', 'change-request/', PARAM_RAW_TRIMMED], ['changeapi', 'https://api.github.com', PARAM_URL],
            ['changeghrepo', '', PARAM_RAW_TRIMMED], ['changetokenenv', 'COURSECODE_GIT_TOKEN', PARAM_ALPHANUMEXT],
            ['changepreview', '', PARAM_RAW_TRIMMED],
        ] as [$name, $default, $type]
    ) {
        $settings->add(new admin_setting_configtext(
            "local_coursecode/$name",
            get_string($name, 'local_coursecode'),
            get_string("{$name}_desc", 'local_coursecode'),
            $default,
            $type
        ));
    }
    $ADMIN->add('localplugins', $settings);
}
