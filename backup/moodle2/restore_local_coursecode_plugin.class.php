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
 * Restore of local_coursecode: the build state of an activity, onto the restored course module in another course of
 * the same site (a duplicate in the same course, or a backup from another site, gets none; a source outside the course
 * repository is dropped).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_coursecode_plugin extends restore_local_plugin {
    /**
     * Path of the state rows.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [new restore_path_element('coursecode_state', $this->get_pathfor('/coursecodestate'))];
    }

    /**
     * One state row (fp or src) onto the new course module.
     *
     * @param array|object $data row
     */
    public function process_coursecode_state($data) {
        $data = (object) $data;
        if (!in_array($data->name, ['fp', 'src'], true)) {
            return;
        }
        // Only a copy on this site into another course keeps the state (a duplicate in the same course is not the
        // built activity), and a build source only when it points into this site's course repository: the source names
        // server folders and files, so one from a backup file is never trusted.
        $samecourse = (int) $this->task->get_courseid() === (int) $this->task->get_info()->original_course_id;
        if (!$this->task->is_samesite() || $samecourse) {
            return;
        }
        // A source names files of the course repository: only who manages blueprints may bring one in (a crafted
        // backup could otherwise point at another course's unit folder).
        if ($data->name === 'src') {
            $userid = (int) $this->task->get_userid();
            $manager = $userid > 0 && has_capability('local/blueprint:manage', \context_system::instance(), $userid);
            if (!$manager || !\local_coursecode\builder::source_ok(json_decode((string) $data->value, true))) {
                return;
            }
        }
        $cmid = (int) $this->task->get_moduleid();
        $courseid = (int) $this->task->get_courseid();
        \local_coursecode\local\state::set('cm', $cmid, (string) $data->name, (string) $data->value, 0, $courseid);
    }
}
