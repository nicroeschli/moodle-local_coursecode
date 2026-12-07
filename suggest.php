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
 * Suggestion mode on an activity page (amd/src/suggest.js), JSON only:
 * - action=list (POST): the open suggestions of the activity with their anchors (the markers on the page): every one for
 *   reviewers, their own for those who may suggest (as the change request list);
 * - action=create (POST): a new suggestion with its anchor (selected words with context, or a block), the new version,
 *   a note and an optional screenshot (plain file upload), for holders of local/coursecode:suggestchange.
 * Everyone else gets 403. Both need the session key.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);
require(__DIR__ . '/../../config.php');

use local_coursecode\change\anchor;
use local_coursecode\change\request;

$cmid = required_param('cmid', PARAM_INT);
$action = optional_param('action', 'list', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($cmid);
require_login($course, false, null, false, true);
require_sesskey();

$out = function (int $code, array $data) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$uid = (int) $USER->id;
$suggest = !isguestuser() && $cm->uservisible && request::can_suggest($cm, $uid);
$review = !isguestuser() && $cm->uservisible && request::can_review($cm, $uid);
if (!$suggest && !$review) {
    $out(403, ['error' => get_string('change_forbidden', 'local_coursecode')]);
}
// POST only: the sesskey never travels in a URL, where access logs and the browser history keep it.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    $out(405, ['error' => 'POST required']);
}

if ($action === 'create') {
    if (!$suggest || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $out(403, ['error' => get_string('change_forbidden', 'local_coursecode')]);
    }
    $a = anchor::clean(json_decode(required_param('anchor', PARAM_RAW), true));
    $note = trim(optional_param('note', '', PARAM_TEXT));
    $new = trim(str_replace("\r\n", "\n", optional_param('newtext', '', PARAM_RAW)));
    if (!$a) {
        $out(400, ['error' => get_string('change_badanchor', 'local_coursecode')]);
    }
    $text = $a['type'] === 'text';
    $changed = $text && anchor::collapse($new) !== trim($a['exact']);
    if (!$changed && $note === '') {
        $out(400, ['error' => get_string($text ? 'change_nothing' : 'change_noteneeded', 'local_coursecode')]);
    }
    $old = $text && $changed ? trim($a['exact']) : '';
    $id = request::create($cm, $uid, $note, $old, $changed ? $new : '', 0, $a);
    if (!empty($_FILES['screenshot']['tmp_name']) && is_uploaded_file($_FILES['screenshot']['tmp_name'])) {
        try {
            $up = $_FILES['screenshot'];
            request::attach_screenshot($id, (int) $course->id, $up['tmp_name'], (string) $up['name']);
        } catch (moodle_exception $e) {
            $DB->delete_records(request::TABLE, ['id' => $id]);
            $out(400, ['error' => $e->getMessage()]);
        }
    }
    $out(200, ['id' => $id, 'message' => get_string('change_saved', 'local_coursecode')]);
}

// As on the list (request::visible): reviewers see every open suggestion of the activity, others their own.
$items = [];
foreach (request::open_on((int) $cm->id) as $r) {
    if (!$review && (int) $r->userid !== $uid) {
        continue;
    }
    $a = request::anchor_of($r);
    $u = core_user::get_user((int) $r->userid);
    $items[] = ['id' => (int) $r->id, 'anchor' => $a, 'note' => (string) $r->note, 'oldtext' => (string) $r->oldtext,
        'newtext' => (string) $r->newtext, 'segments' => $a && $a['type'] === 'text' && $r->oldtext !== '' ?
            anchor::segments($a, (string) $r->newtext) : null,
        'by' => $u ? fullname($u) : '-',
        'when' => userdate((int) $r->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
        'status' => get_string('change_status_open', 'local_coursecode'), 'needsedit' => (bool) $r->needsedit,
        'url' => (new moodle_url('/local/coursecode/changes.php', ['id' => $r->id]))->out(false)];
}
$out(200, ['items' => $items, 'cansuggest' => $suggest]);
