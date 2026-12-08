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

namespace local_coursecode\change;

/**
 * Change requests: someone who teaches a course (local/coursecode:suggestchange) marks a problem in an activity or
 * proposes a fix (text now -> proposed text, an optional screenshot, a note) without editing the course (e.g. a run that
 * is locked). A reviewer (local/coursecode:reviewchanges) accepts or rejects it with a comment. Accept with a proposed
 * text: the activity's file in the source course's folder (source) gets the replacement on a new branch of the content
 * repository (repo), one commit, pushed, and a pull request (github) whose body names the change and the preview link.
 * Merging it is the normal content workflow (the source course gets the change, runs on their next pull). A failed
 * accept keeps the request open with the error; accept again to retry.
 *
 * Suggestion mode: a request made on the page carries an anchor (anchor: the selected words with their context, or a
 * picture, code box or table) and the hash of the activity's content at that time. Accept then replaces only what differs,
 * at the quoted place; when the quote is no longer there with its context the request is flagged "needs manual edit"
 * (needsedit) and stays open, never guessed. The reviewer changes the file by hand and accepts it as done by hand.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class request {
    /** Table. */
    const TABLE = 'local_coursecode_change';
    /** Capability to suggest. */
    const SUGGEST = 'local/coursecode:suggestchange';
    /** Capability to review. */
    const REVIEW = 'local/coursecode:reviewchanges';
    /** File area of the screenshot (course context, item = request id). */
    const AREA = 'changeshot';
    /** Statuses. */
    const STATUSES = ['open', 'accepted', 'rejected'];

    /**
     * Whether the user may suggest a change on this activity: the capability and a course with a file side.
     *
     * @param \cm_info $cm activity
     * @param int $userid user
     * @return bool
     */
    public static function can_suggest(\cm_info $cm, int $userid): bool {
        return has_capability(self::SUGGEST, \context_course::instance($cm->course), $userid)
            && source::target($cm->get_course()) !== null;
    }

    /**
     * Whether the user reviews change requests of this activity's course (and the course has a file side).
     *
     * @param \cm_info $cm activity
     * @param int $userid user
     * @return bool
     */
    public static function can_review(\cm_info $cm, int $userid): bool {
        return has_capability(self::REVIEW, \context_course::instance($cm->course), $userid)
            && source::target($cm->get_course()) !== null;
    }

    /**
     * sha1 of the activity's content as it is now (a page's content, else the intro): which version a suggestion saw.
     *
     * @param \cm_info $cm activity
     * @return string hash ('' when the activity has neither)
     */
    public static function content_hash(\cm_info $cm): string {
        global $DB;
        $field = $cm->modname === 'page' ? 'content' : 'intro';
        if (!array_key_exists($field, $DB->get_columns($cm->modname))) {
            return '';
        }
        $text = $DB->get_field($cm->modname, $field, ['id' => $cm->instance]);
        return $text === false || $text === null ? '' : sha1((string) $text);
    }

    /**
     * Open requests of one activity, oldest first (the markers on its page).
     *
     * @param int $cmid activity
     * @return array id => record
     */
    public static function open_on(int $cmid): array {
        global $DB;
        return $DB->get_records(self::TABLE, ['cmid' => $cmid, 'status' => 'open'], 'timecreated ASC, id ASC');
    }

    /**
     * The anchor of a request (decoded), null for a general suggestion.
     *
     * @param \stdClass $r request
     * @return array|null anchor
     */
    public static function anchor_of(\stdClass $r): ?array {
        $a = json_decode((string) ($r->anchor ?? ''), true);
        return anchor::clean($a);
    }

    /**
     * Store a new request (screenshot: a draft item id of the form's file manager, 0 = none).
     *
     * @param \cm_info $cm activity
     * @param int $userid who suggests it
     * @param string $note what is wrong
     * @param string $oldtext text now ('' = only a note)
     * @param string $newtext proposed text
     * @param int $draftid draft item id of the screenshot
     * @param array|null $anchor where on the page (anchor::clean()), null = a general suggestion
     * @return int request id
     */
    public static function create(
        \cm_info $cm,
        int $userid,
        string $note,
        string $oldtext = '',
        string $newtext = '',
        int $draftid = 0,
        ?array $anchor = null
    ): int {
        global $DB;
        $now = time();
        $id = (int) $DB->insert_record(self::TABLE, ['courseid' => $cm->course, 'cmid' => $cm->id,
            'idnumber' => (string) $cm->idnumber, 'name' => \core_text::substr($cm->name, 0, 255), 'userid' => $userid,
            'note' => trim($note), 'oldtext' => $oldtext, 'newtext' => $newtext, 'status' => 'open', 'reviewerid' => 0,
            'sourcefile' => '', 'branch' => '', 'commitsha' => '', 'prurl' => '',
            'anchor' => $anchor ? json_encode($anchor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'contenthash' => self::content_hash($cm), 'needsedit' => 0,
            'timecreated' => $now, 'timemodified' => $now]);
        if ($draftid) {
            $ctxid = \context_course::instance($cm->course)->id;
            file_save_draft_area_files($draftid, $ctxid, 'local_coursecode', self::AREA, $id, self::file_options());
            self::keep_raster_images($ctxid, $id);
        }
        return $id;
    }

    /**
     * Delete stored screenshots that are not a raster image by content: core does not apply accepted_types when it
     * saves a draft area, and an extension says nothing about the bytes.
     *
     * @param int $ctxid course context id
     * @param int $id request id
     */
    private static function keep_raster_images(int $ctxid, int $id): void {
        $ok = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
        foreach (get_file_storage()->get_area_files($ctxid, 'local_coursecode', self::AREA, $id, 'id', false) as $f) {
            $info = $f->get_imageinfo();
            if (!$info || !in_array($info['mimetype'] ?? '', $ok, true)) {
                $f->delete();
            }
        }
    }

    /**
     * Store an uploaded screenshot (suggestion mode: a plain file input) with a request: one image up to the size of
     * file_options(); anything else is refused.
     *
     * @param int $id request id
     * @param int $courseid course of the request
     * @param string $path uploaded file (temporary path)
     * @param string $filename original name
     */
    public static function attach_screenshot(int $id, int $courseid, string $path, string $filename): void {
        $max = self::file_options()['maxbytes'];
        $info = @getimagesize($path);
        $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!is_file($path) || filesize($path) > $max || !$info || !isset($types[$info[2]])) {
            throw new \moodle_exception('change_badshot', 'local_coursecode');
        }
        $name = clean_filename(pathinfo($filename, PATHINFO_FILENAME)) ?: 'screenshot';
        $fs = get_file_storage();
        $ctxid = \context_course::instance($courseid)->id;
        $fs->delete_area_files($ctxid, 'local_coursecode', self::AREA, $id);
        $fs->create_file_from_pathname(['contextid' => $ctxid, 'component' => 'local_coursecode', 'filearea' => self::AREA,
            'itemid' => $id, 'filepath' => '/', 'filename' => $name . '.' . $types[$info[2]]], $path);
    }

    /**
     * File manager options of the screenshot.
     *
     * @return array options
     */
    public static function file_options(): array {
        // Raster images only: the 'image' group also lets SVG (script-capable) through.
        return ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => 5 * 1024 * 1024,
            'accepted_types' => ['.png', '.jpg', '.jpeg', '.gif', '.webp']];
    }

    /**
     * Requests the user may see: as reviewer every request of a course where they review, else their own.
     *
     * @param int $userid user
     * @param string $status status filter ('' = all)
     * @return array id => record (newest first) with 'canreview'
     */
    public static function visible(int $userid, string $status = ''): array {
        global $DB;
        // Inner join: a request of a deleted course is never listed.
        $where = $status !== '' ? 'WHERE ch.status = :status' : '';
        $sql = "SELECT ch.* FROM {" . self::TABLE . "} ch JOIN {course} c ON c.id = ch.courseid $where
                ORDER BY ch.timecreated DESC, ch.id DESC";
        $out = [];
        foreach ($DB->get_records_sql($sql, $status !== '' ? ['status' => $status] : []) as $r) {
            $ctx = \context_course::instance((int) $r->courseid, IGNORE_MISSING);
            $r->canreview = $ctx && has_capability(self::REVIEW, $ctx, $userid);
            if ($r->canreview || (int) $r->userid === $userid) {
                $out[$r->id] = $r;
            }
        }
        return $out;
    }

    /**
     * Whether the user reviews in at least one course (the review list's entry points).
     *
     * @param int $userid user
     * @return bool
     */
    public static function is_reviewer(int $userid): bool {
        return has_capability(self::REVIEW, \context_system::instance(), $userid)
            || (bool) get_user_capability_course(self::REVIEW, $userid, false, '', '', 1);
    }

    /**
     * Number of open requests the user reviews.
     *
     * @param int $userid user
     * @return int count
     */
    public static function open_count(int $userid): int {
        return count(array_filter(self::visible($userid, 'open'), fn($r) => $r->canreview));
    }

    /**
     * Reject an open request.
     *
     * @param int $id request id
     * @param int $reviewerid reviewer
     * @param string $comment why (required)
     */
    public static function reject(int $id, int $reviewerid, string $comment): void {
        global $DB;
        $r = self::open_for($id, $reviewerid);
        trim($comment) !== '' || throw new \moodle_exception('change_commentneeded', 'local_coursecode');
        $DB->update_record(self::TABLE, ['id' => $r->id, 'status' => 'rejected', 'reviewerid' => $reviewerid,
            'reviewcomment' => trim($comment), 'timereviewed' => time(), 'timemodified' => time(), 'lasterror' => null]);
    }

    /**
     * An open request the reviewer may decide; throws otherwise.
     *
     * @param int $id request id
     * @param int $reviewerid reviewer
     * @return \stdClass request
     */
    private static function open_for(int $id, int $reviewerid): \stdClass {
        global $DB;
        $r = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
        require_capability(self::REVIEW, \context_course::instance((int) $r->courseid), $reviewerid);
        $r->status === 'open' || throw new \moodle_exception('change_notopen', 'local_coursecode');
        return $r;
    }

    /**
     * Accept an open request. With a proposed text: branch, commit and push in the content repository and a pull
     * request (when the API is set); without a repository the request is accepted and the file named for a change by
     * hand. A failure keeps the request open with the error and throws.
     *
     * @param int $id request id
     * @param int $reviewerid reviewer
     * @param string $comment comment (optional)
     * @param string|null $oldtext corrected text now (null = keep)
     * @param string|null $newtext corrected proposed text (null = keep)
     * @param bool $byhand the reviewer changed the file by hand (needs manual edit): record the decision, no commit
     * @return \stdClass the accepted request
     */
    public static function accept(
        int $id,
        int $reviewerid,
        string $comment = '',
        ?string $oldtext = null,
        ?string $newtext = null,
        bool $byhand = false
    ): \stdClass {
        global $DB;
        $r = self::open_for($id, $reviewerid);
        $r->oldtext = $oldtext ?? (string) $r->oldtext;
        $r->newtext = $newtext ?? (string) $r->newtext;
        $r->reviewcomment = trim($comment);
        $DB->update_record(self::TABLE, ['id' => $r->id, 'oldtext' => $r->oldtext, 'newtext' => $r->newtext,
            'reviewcomment' => $r->reviewcomment, 'timemodified' => time()]);
        try {
            $notext = trim($r->newtext) === '' && trim($r->oldtext) === '';
            $done = $notext ? [] : ($byhand ? self::hand_file($r) : self::publish($r, $reviewerid));
        } catch (\Throwable $e) {
            $needs = $e instanceof \moodle_exception && $e->errorcode === 'change_needsedit';
            $DB->update_record(self::TABLE, ['id' => $r->id, 'lasterror' => \core_text::substr($e->getMessage(), 0, 2000),
                'timemodified' => time(), 'needsedit' => $needs ? 1 : 0]);
            throw $e;
        }
        $upd = ['id' => $r->id, 'status' => 'accepted', 'reviewerid' => $reviewerid, 'timereviewed' => time(),
            'timemodified' => time(), 'lasterror' => null] + $done;
        $DB->update_record(self::TABLE, $upd);
        return $DB->get_record(self::TABLE, ['id' => $r->id]);
    }

    /**
     * The token of the content repository and API: only the environment variable named in changetokenenv (never
     * stored in the database, so it is in no backup and no admin can read it). Never shown anywhere. The name must
     * start with COURSECODE_, so the setting cannot send another secret of the process (database, mail) to the API.
     *
     * @return string token ('' = none)
     */
    public static function token(): string {
        $env = (string) (get_config('local_coursecode', 'changetokenenv') ?: 'COURSECODE_GIT_TOKEN');
        return str_starts_with($env, 'COURSECODE_') ? (string) getenv($env) : '';
    }

    /**
     * Branch name of a request: prefix + id + slug of the activity name.
     *
     * @param \stdClass $r request
     * @return string branch
     */
    public static function branch_name(\stdClass $r): string {
        $prefix = (string) (get_config('local_coursecode', 'changebranchprefix') ?: 'change-request/');
        return $prefix . $r->id . '-' . rtrim(substr(\local_coursecode\engine::slug((string) $r->name), 0, 40), '-');
    }

    /**
     * Write the replacement into the source file; branch, commit, push and pull request when a repository is set.
     *
     * @param \stdClass $r request
     * @param int $reviewerid reviewer
     * @return array fields to store (sourcefile, branch, commitsha, prurl)
     */
    private static function publish(\stdClass $r, int $reviewerid): array {
        global $DB;
        trim($r->oldtext) !== '' || throw new \moodle_exception('change_needsold', 'local_coursecode');
        $course = get_course((int) $r->courseid);
        $src = source::target($course) ?? throw new \moodle_exception('change_nosource', 'local_coursecode');
        $cfg = get_config('local_coursecode');
        $remote = trim((string) ($cfg->changerepo ?? ''));
        $path = trim((string) ($cfg->changepath ?? ''), '/') ?: 'courses';
        if ($remote === '') {
            // No repository: name the file (from the site's course folder) for a change by hand.
            return self::hand_file($r);
        }
        $base = trim((string) ($cfg->changebase ?? '')) ?: 'main';
        $token = self::token();
        $git = \core\di::get(repo_factory::class)->make($remote, $base, repo::workdir(), $token);
        $branch = self::branch_name($r);
        $lock = \core\lock\lock_config::get_lock_factory('local_coursecode_change')->get_lock('repo', 60)
            ?: throw new \moodle_exception('change_busy', 'local_coursecode');
        try {
            $git->branch($branch);
            $courses = repo::workdir() . "/$path";
            $loc = source::locate($courses, (string) $src->idnumber, (string) $r->idnumber)
                ?? throw new \moodle_exception('change_nofile', 'local_coursecode', '', $r->idnumber);
            $file = "$courses/{$loc['rel']}";
            file_put_contents($file, self::changed((string) file_get_contents($file), $r, $loc['step']));
            $who = \core_user::get_user((int) $r->userid);
            $author = ($who ? fullname($who) : 'Moodle') . ' <' . (\core_user::get_noreply_user()->email ?: 'noreply@localhost') . '>';
            $title = get_string('change_prtitle', 'local_coursecode', (object) ['id' => $r->id, 'name' => $r->name]);
            $sha = $git->commit_push("$path/{$loc['rel']}", $title . "\n\n" . trim($r->note), $author, $branch);
        } finally {
            $lock->release();
        }
        $prurl = '';
        $api = trim((string) ($cfg->changeapi ?? ''));
        $ghrepo = trim((string) ($cfg->changeghrepo ?? ''));
        if ($api !== '' && $ghrepo !== '') {
            $token !== '' || throw new \moodle_exception('change_notoken', 'local_coursecode');
            $body = self::pr_body($r, $course, "$path/{$loc['rel']}", $branch, $ghrepo, $reviewerid);
            $prurl = (new github($api, $ghrepo, $token))->pull_request($branch, $base, $title, $body);
        }
        return ['sourcefile' => $loc['rel'], 'branch' => $branch, 'commitsha' => $sha, 'prurl' => $prurl];
    }

    /**
     * The file to change by hand (from the site's course folder): ['sourcefile' => path relative to it, '' = unknown].
     *
     * @param \stdClass $r request
     * @return array fields to store
     */
    private static function hand_file(\stdClass $r): array {
        $src = source::target(get_course((int) $r->courseid));
        $dir = (string) get_config('local_coursecode', 'coursesdir');
        $loc = $src ? source::locate($dir, (string) $src->idnumber, (string) $r->idnumber) : null;
        return ['sourcefile' => $loc ? $loc['rel'] : ''];
    }

    /**
     * A file's content with the request applied: at the quoted place (suggestion mode, the quote unchanged by the
     * reviewer), else the text now replaced exactly once (form suggestions, or texts the reviewer corrected).
     *
     * @param string $content file content
     * @param \stdClass $r request
     * @param bool $step a step file (first line = header, never touched)
     * @return string new content
     */
    public static function changed(string $content, \stdClass $r, bool $step): string {
        $a = self::anchor_of($r);
        if (!$a || $a['type'] !== 'text' || anchor::collapse(trim((string) $r->oldtext)) !== trim($a['exact'])) {
            return source::replace($content, (string) $r->oldtext, (string) $r->newtext, $step);
        }
        [$head, $body] = $step ? source::split_head($content) : ['', $content];
        return $head . anchor::apply($body, $a, (string) $r->newtext);
    }

    /**
     * Markdown body of the pull request: course and activity, note, replacement, who suggested and accepted it, the
     * preview link (setting changepreview with {branch}, {branchq} = URL-encoded, and {repo}).
     *
     * @param \stdClass $r request
     * @param \stdClass $course course of the activity
     * @param string $file changed file in the repository
     * @param string $branch branch
     * @param string $ghrepo owner/name
     * @param int $reviewerid reviewer
     * @return string Markdown
     */
    public static function pr_body(\stdClass $r, \stdClass $course, string $file, string $branch, string $ghrepo, int $reviewerid): string {
        $s = fn($k, $a = null) => get_string($k, 'local_coursecode', $a);
        $user = fn($id) => ($u = \core_user::get_user((int) $id)) ? fullname($u) : '-';
        $quote = fn($t) => '> ' . str_replace("\n", "\n> ", trim((string) $t));
        $lines = ['## ' . $s('change_prheading', $r->id), '',
            '- ' . $s('change_course') . ': ' . format_string($course->fullname) . ' (' . $course->shortname . ')',
            '- ' . $s('change_activity') . ': ' . $r->name . ' (`' . $r->idnumber . '`)',
            '- ' . $s('change_file') . ': `' . $file . '`',
            '- ' . $s('change_by') . ': ' . $user($r->userid) . ', ' . userdate($r->timecreated, '%d.%m.%Y %H:%M'),
            '- ' . $s('change_acceptedby') . ': ' . $user($reviewerid), '',
            '### ' . $s('change_note'), $quote($r->note), '',
            '### ' . $s('change_oldtext'), $quote($r->oldtext), '',
            '### ' . $s('change_newtext'), $r->newtext === '' ? '_' . $s('change_removed') . '_' : $quote($r->newtext)];
        if (trim((string) $r->reviewcomment) !== '') {
            array_push($lines, '', '### ' . $s('change_comment'), $quote($r->reviewcomment));
        }
        if (($tpl = trim((string) get_config('local_coursecode', 'changepreview'))) !== '') {
            $preview = str_replace(['{branch}', '{branchq}', '{repo}'], [$branch, rawurlencode($branch), $ghrepo], $tpl);
            array_push($lines, '', '### ' . $s('change_preview'), $preview);
        }
        array_push($lines, '', $s('change_aftermerge'));
        return implode("\n", $lines);
    }
}
