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
 * Library functions of local_coursecode.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * "Content health" and "Change requests" in the course navigation, for users who hold the capabilities (setting
 * coursenav; the pages themselves check access again).
 *
 * @param navigation_node $navigation course navigation
 * @param stdClass $course course
 * @param context $context course context
 */
function local_coursecode_extend_navigation_course($navigation, $course, $context) {
    $nav = get_config('local_coursecode', 'coursenav');
    if ($nav !== false && !$nav) {
        return;
    }
    if (has_capability('local/coursecode:viewhealth', $context)) {
        $navigation->add(
            get_string('health_title', 'local_coursecode'),
            new moodle_url('/local/coursecode/health.php', ['course' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_coursecode_health',
            new pix_icon('i/report', '')
        );
    }
    if (has_capability('local/coursecode:reviewchanges', $context)) {
        $navigation->add(
            get_string('change_title', 'local_coursecode'),
            new moodle_url('/local/coursecode/changes.php'),
            navigation_node::TYPE_SETTING,
            null,
            'local_coursecode_changes',
            new pix_icon('i/edit', '')
        );
    }
}

/**
 * Serve the screenshot of a change request: to the person who suggested it and to reviewers of the course.
 *
 * @param stdClass $course course
 * @param stdClass|null $cm unused
 * @param context $context course context
 * @param string $filearea file area
 * @param array $args item id, file name
 * @param bool $forcedownload force download
 * @param array $options options
 * @return bool false when not found
 */
function local_coursecode_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;
    if ($context->contextlevel !== CONTEXT_COURSE || $filearea !== \local_coursecode\change\request::AREA) {
        return false;
    }
    require_login($course, false);
    $id = (int) array_shift($args);
    $r = $DB->get_record(\local_coursecode\change\request::TABLE, ['id' => $id, 'courseid' => $course->id]);
    if (!$r || ((int) $r->userid !== (int) $USER->id && !has_capability(\local_coursecode\change\request::REVIEW, $context))) {
        return false;
    }
    $file = get_file_storage()->get_file($context->id, 'local_coursecode', $filearea, $id, '/', (string) array_pop($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
