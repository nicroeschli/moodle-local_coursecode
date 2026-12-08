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
 * Change requests: the list (reviewers: every request of the courses where they hold local/coursecode:reviewchanges;
 * others who may suggest changes: their own suggestions) with a status filter, and one request (?id=) with its texts, screenshot, decision,
 * branch and pull request; reviewers accept or reject an open one there. Nobody else may open it (403).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_coursecode\change\anchor;
use local_coursecode\change\request;

$id = optional_param('id', 0, PARAM_INT);
$status = optional_param('status', 'open', PARAM_ALPHA);
$status = in_array($status, array_merge(request::STATUSES, ['all']), true) ? $status : 'open';
$listurl = new moodle_url('/local/coursecode/changes.php');
$url = $id ? new moodle_url($listurl, ['id' => $id]) : new moodle_url($listurl, ['status' => $status]);
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('local-coursecode-changespage');
$title = get_string('change_title', 'local_coursecode');
$PAGE->set_title($title);
require_login(null, false);

$uid = (int) $USER->id;
$reviewer = !isguestuser() && request::is_reviewer($uid);
$all = isguestuser() ? [] : request::visible($uid);
$forbidden = function () {
    global $OUTPUT;
    http_response_code(403);
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('change_forbidden', 'local_coursecode'), \core\output\notification::NOTIFY_ERROR, false);
    echo $OUTPUT->footer();
    exit;
};
$suggests = !isguestuser() && (bool) get_user_capability_course(request::SUGGEST, $uid, false, '', '', 1);
if (!$reviewer && !$all && !$suggests || ($id && !isset($all[$id]))) {
    $forbidden();
}
$PAGE->set_heading($title);
$PAGE->navbar->add($title, $listurl);

$s = fn($k, $a = null) => get_string($k, 'local_coursecode', $a);
$name = fn($userid) => ($u = core_user::get_user((int) $userid)) ? fullname($u) : '-';
$date = fn($t) => userdate((int) $t, get_string('strftimedatetimeshort', 'langconfig'));
// Where on the page: the changed words highlighted in their context, or the block, or none (general suggestion).
$where = function (stdClass $r) use ($s) {
    $a = request::anchor_of($r);
    if ($a && $a['type'] === 'text') {
        $g = $r->oldtext !== '' ? anchor::segments($a, (string) $r->newtext)
            : ['before' => ltrim($a['prefix']), 'same1' => $a['exact'], 'del' => '', 'ins' => '', 'same2' => '',
                'after' => rtrim($a['suffix'])];
        return ['context' => $g + ['hasbefore' => $g['before'] !== '', 'hasafter' => $g['after'] !== '']];
    }
    if ($a && $a['type'] === 'block') {
        return ['block' => $s('suggest_block_' . $a['kind']) . ': ' . $a['label']];
    }
    return ['general' => true];
};
$row = function (stdClass $r) use ($s, $name, $date, $listurl, $where) {
    $course = get_course((int) $r->courseid);
    $cm = get_fast_modinfo($course)->get_cms()[$r->cmid] ?? null;
    return $where($r) + ['id' => (int) $r->id, 'needsedit' => $r->status === 'open' && !empty($r->needsedit),
        'name' => format_string($r->name), 'course' => format_string($course->shortname),
        'courseurl' => (new moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
        'activityurl' => $cm && $cm->url ? $cm->url->out(false) : '',
        'by' => $name($r->userid), 'when' => $date($r->timecreated), 'note' => shorten_text($r->note, 140),
        'status' => $r->status, 'statuslabel' => $s('change_status_' . $r->status),
        'hastext' => trim((string) $r->oldtext) !== '', 'error' => (bool) $r->lasterror,
        'url' => (new moodle_url($listurl, ['id' => $r->id]))->out(false),
        'action' => $r->canreview && $r->status === 'open' ? $s('change_review') : $s('change_view')];
};

if ($id) {
    $r = $all[$id];
    $form = null;
    if ($r->canreview && $r->status === 'open') {
        $form = new \local_coursecode\form\review($url, ['needsedit' => !empty($r->needsedit)]);
        $form->set_data(['id' => $r->id, 'oldtext' => $r->oldtext, 'newtext' => $r->newtext]);
        if ($data = $form->get_data()) {
            try {
                if (!empty($data->reject)) {
                    request::reject($r->id, $uid, (string) $data->comment);
                    redirect($url, $s('change_rejected'), null, \core\output\notification::NOTIFY_SUCCESS);
                }
                [$old, $new] = [trim((string) $data->oldtext), trim((string) $data->newtext)];
                $byhand = !empty($data->byhand);
                $done = request::accept($r->id, $uid, (string) $data->comment, $old, $new, $byhand);
                $msg = $done->prurl ? 'change_acceptedpr' : ($done->branch ? 'change_acceptedbranch'
                    : (trim((string) $done->oldtext) !== '' ? 'change_acceptedhand' : 'change_acceptednote'));
                $msg = $byhand ? 'change_acceptedbyhand' : $msg;
                redirect($url, $s($msg, $done->sourcefile), null, \core\output\notification::NOTIFY_SUCCESS);
            } catch (moodle_exception $e) {
                redirect($url, $s('change_failed', $e->getMessage()), null, \core\output\notification::NOTIFY_ERROR);
            }
        }
    }
    $ctx = context_course::instance((int) $r->courseid);
    $shot = null;
    foreach (get_file_storage()->get_area_files($ctx->id, 'local_coursecode', request::AREA, $r->id, 'id', false) as $f) {
        $shot = moodle_url::make_pluginfile_url($ctx->id, 'local_coursecode', request::AREA, $r->id, '/', $f->get_filename())->out(false);
    }
    $data = $row($r) + ['back' => $listurl->out(false), 'fullnote' => $r->note,
        'oldtext' => (string) $r->oldtext, 'newtext' => (string) $r->newtext, 'removed' => $r->oldtext !== '' && $r->newtext === '',
        'shot' => $shot, 'decided' => $r->status !== 'open', 'reviewer' => $r->reviewerid ? $name($r->reviewerid) : '',
        'reviewed' => $r->timereviewed ? $date($r->timereviewed) : '', 'comment' => (string) $r->reviewcomment,
        'sourcefile' => (string) $r->sourcefile, 'branch' => (string) $r->branch, 'commit' => substr((string) $r->commitsha, 0, 10),
        'prurl' => \local_coursecode\change\github::safe_url((string) $r->prurl), 'lasterror' => (string) $r->lasterror, 'review' => (bool) $form];
    $PAGE->navbar->add(format_string($r->name));
    $PAGE->set_title(format_string($r->name) . ' | ' . $title);
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('local_coursecode/changes', ['detail' => $data]);
    if ($form) {
        echo html_writer::start_div('local-coursecode-changes change-reviewform', ['data-change-review' => $r->id]);
        echo $OUTPUT->heading($s('change_decide'), 3);
        $form->display();
        echo html_writer::end_div();
    }
    echo $OUTPUT->footer();
    exit;
}

$rows = array_values(array_map($row, array_filter($all, fn($r) => $status === 'all' || $r->status === $status)));
$filters = array_map(fn($st) => ['key' => $st, 'label' => $st === 'all' ? $s('change_status_all') : $s('change_status_' . $st),
    'url' => (new moodle_url($listurl, ['status' => $st]))->out(false), 'current' => $st === $status,
    'n' => count(array_filter($all, fn($r) => $st === 'all' || $r->status === $st))], array_merge(request::STATUSES, ['all']));
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_coursecode/changes', ['list' => [
    'intro' => $reviewer ? $s('change_intro_review') : $s('change_intro_mine'),
    'filters' => $filters, 'rows' => $rows, 'hasrows' => (bool) $rows, 'reviewer' => $reviewer,
    'empty' => $s('change_empty_' . $status)]]);
echo $OUTPUT->footer();
