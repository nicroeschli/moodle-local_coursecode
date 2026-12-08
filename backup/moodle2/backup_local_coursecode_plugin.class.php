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
 * Backup of local_coursecode: the build state of an activity built from course files (cm/fp fingerprint, cm/src
 * source), so a copy of the course (a template or a run) is still recognised as built and can be rebuilt from the
 * same files.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_coursecode_plugin extends backup_local_plugin {
    /**
     * State rows of the activity.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $state = new backup_nested_element('coursecodestate', ['id'], ['name', 'value']);
        $wrapper->add_child($state);
        $sql = "SELECT id, name, value FROM {local_coursecode_cm} WHERE cmid = ? AND name IN ('fp', 'src')";
        $state->set_source_sql($sql, [backup::VAR_MODID]);
        return $plugin;
    }
}
