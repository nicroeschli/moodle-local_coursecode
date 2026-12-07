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
 * Content health page: per course what is wrong or ageing in its content (signals of every health check provider),
 * counts per severity, worst course first, a drill-down per course with links to fix, CSV export and the link check
 * refresh (an adhoc task; the page itself never requests a link). Courses where the user holds
 * local/coursecode:viewhealth (authors and managers); anyone else gets 403.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');

use local_coursecode\health\links;
use local_coursecode\health\page;
use local_coursecode\health\registry;

$courseid = optional_param('course', 0, PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$url = page::url(array_filter(['course' => $courseid]));
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('local-coursecode-healthpage');
$title = get_string('health_title', 'local_coursecode');
$PAGE->set_title($title);
require_login(null, false);

$courses = isguestuser() ? [] : registry::courses((int) $USER->id);
$seesite = !isguestuser() && page::sees_site();
if (!$courses && !$seesite || ($courseid && !isset($courses[$courseid]))) {
    http_response_code(403);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('health_forbidden', 'local_coursecode'), \core\output\notification::NOTIFY_ERROR, false);
    echo $OUTPUT->footer();
    exit;
}

if (data_submitted() && optional_param('action', '', PARAM_ALPHA) === 'refresh') {
    require_sesskey();
    links::queue_refresh((int) $USER->id);
    redirect($url, get_string('health_refreshqueued', 'local_coursecode'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$PAGE->set_heading($title);
$PAGE->navbar->add($title, page::url());
if ($courseid) {
    $course = $courses[$courseid];
    $report = registry::course($course);
    if ($download === 'csv') {
        $name = 'content-health-' . clean_filename($course->shortname);
        csv_export_writer::download_array($name, page::csv([['course' => $course] + $report], null));
        exit;
    }
    $PAGE->navbar->add(format_string($course->shortname));
    $PAGE->set_title(format_string($course->fullname) . ' | ' . $title);
    $data = page::course($course, $report);
} else {
    $rows = registry::report($courses);
    $site = $seesite ? registry::site() : null;
    if ($download === 'csv') {
        csv_export_writer::download_array('content-health', page::csv($rows, $site));
        exit;
    }
    $data = page::overview($rows, $site);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_coursecode/health', $data);
echo $OUTPUT->footer();
