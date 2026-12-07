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
 * Restore of local_coursecode: the build state of an activity, onto the restored course module in another course
 * (a duplicate in the same course gets none).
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
        // A duplicate in the same course is not the built activity: only copies into another course keep the state.
        if ((int) $this->task->get_courseid() === (int) $this->task->get_info()->original_course_id) {
            return;
        }
        $cmid = (int) $this->task->get_moduleid();
        $courseid = (int) $this->task->get_courseid();
        \local_coursecode\local\state::set('cm', $cmid, (string) $data->name, (string) $data->value, 0, $courseid);
    }
}
