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

namespace local_coursecode;

/**
 * Event observers of local_coursecode: state rows go with their course or activity.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A deleted course: its build state rows and its change requests.
     *
     * @param \core\event\course_deleted $event event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        local\state::delete_course((int) $event->objectid);
        $DB->delete_records(change\request::TABLE, ['courseid' => (int) $event->objectid]);
    }

    /**
     * A deleted activity: its build state (fingerprint, source).
     *
     * @param \core\event\course_module_deleted $event event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        local\state::delete_entity('cm', (int) $event->objectid);
    }
}
