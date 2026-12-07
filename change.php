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
 * Suggest a change on an activity (change request): for holders of local/coursecode:suggestchange in a course that has
 * a file side (a run of a blueprint, or a course synced from files). The course itself is not changed; anyone else 403.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_coursecode\change\request;

$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid);
$url = new moodle_url('/local/coursecode/change.php', ['cmid' => $cm->id]);
$PAGE->set_url($url);
// The course, not the activity, is the page's context: a course format may hide an activity page's header.
require_login($course, false);
$PAGE->set_context(context_course::instance($course->id));
$PAGE->set_pagelayout('incourse');
$PAGE->add_body_class('local-coursecode-changepage');
$title = get_string('change_suggest', 'local_coursecode');
$PAGE->set_title(format_string($cm->name) . ' | ' . $title);
$PAGE->set_heading(format_string($course->fullname));

if (isguestuser() || !$cm->uservisible || !request::can_suggest($cm, (int) $USER->id)) {
    http_response_code(403);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('change_forbidden', 'local_coursecode'), \core\output\notification::NOTIFY_ERROR, false);
    echo $OUTPUT->footer();
    exit;
}

$back = $cm->url ?: new moodle_url('/course/view.php', ['id' => $course->id]);
$form = new \local_coursecode\form\suggest($url);
$draft = file_get_submitted_draft_itemid('screenshot');
$ctxid = context_course::instance($course->id)->id;
file_prepare_draft_area($draft, $ctxid, 'local_coursecode', request::AREA, null, request::file_options());
$form->set_data(['cmid' => $cm->id, 'screenshot' => $draft]);
if ($form->is_cancelled()) {
    redirect($back);
}
if ($data = $form->get_data()) {
    [$old, $new] = [trim((string) $data->oldtext), trim((string) $data->newtext)];
    request::create($cm, (int) $USER->id, (string) $data->note, $old, $new, (int) $data->screenshot);
    redirect($back, get_string('change_saved', 'local_coursecode'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_coursecode/change', [
    'title' => $title, 'activity' => format_string($cm->name),
    'mine' => (new moodle_url('/local/coursecode/changes.php'))->out(false),
]);
$form->display();
echo $OUTPUT->footer();
