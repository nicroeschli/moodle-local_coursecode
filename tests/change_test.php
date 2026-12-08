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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/test_local_repo.php');

use local_coursecode\change\request;
use local_coursecode\change\source;

/**
 * Change requests: who may suggest, the request lifecycle (open, rejected with a comment, accepted), accept = branch,
 * one commit and push into a LOCAL bare repository plus a pull request against a mocked GitHub API (never a real one),
 * the text replacement and the privacy API.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(request::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(source::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(change\repo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(change\github::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(privacy\provider::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(change\anchor::class)]
final class change_test extends \advanced_testcase {
    /** @var string Bare repository (the "remote"). */
    private string $remote;

    /** @var \stdClass Course built from the files. */
    private \stdClass $course;

    /** @var \stdClass Trainer (non-editing teacher). */
    private \stdClass $trainer;

    /** @var \stdClass Reviewer (manager). */
    private \stdClass $reviewer;

    /** Step file of the fixture, relative to courses/. */
    const STEP = 'cc-chg/steps/01-first-step.html';

    /**
     * Fixture: a unit with a page and a step folder, committed on main in a repository, a bare clone of it as the remote,
     * the course pushed into Moodle, a trainer and a reviewer.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = make_request_directory();
        $src = "$root/src";
        $files = [
            'courses/cc-chg/course.yaml' => "coursecode: true\nidnumber: cc-chg\nshortname: CC-CHG\nfullname: Change test\n"
                . "category: Course code tests\nformat: topics\nsections:\n"
                . "  - key: intro\n    title: Introduction\n    activities:\n"
                . "      - type: page\n        idnumber: cc-chg-welcome\n        name: Welcome\n"
                . "        content: activities/cc-chg-welcome.html\n"
                . "  - key: steps\n    title: Steps\n    steps: steps\n",
            'courses/cc-chg/activities/cc-chg-welcome.html' => "<p>Open Network &amp; Security, then click Save.</p>\n",
            'courses/' . self::STEP => "<!-- step: {title: First step, kind: lesson} -->\n<p>Go to Menu A and press Start.</p>\n",
        ];
        foreach ($files as $rel => $content) {
            make_writable_directory(dirname("$src/$rel"));
            file_put_contents("$src/$rel", $content);
        }
        $git = new test_local_repo('', 'main', $src);
        $git->git(['init', '--quiet', '--initial-branch=main']);
        $git->git(['add', '.']);
        $git->git(['-c', 'user.name=T', '-c', 'user.email=t@example.com', 'commit', '--quiet', '-m', 'init']);
        $this->remote = "$root/remote.git";
        $git->git(['clone', '--quiet', '--bare', $src, $this->remote], $root);

        engine::push(engine::unit("$src/courses/cc-chg"), [], fn() => null);
        $this->course = get_course((int) $GLOBALS['DB']->get_field('course', 'id', ['idnumber' => 'cc-chg']));
        $gen = $this->getDataGenerator();
        $this->trainer = $gen->create_user(['firstname' => 'Tina', 'lastname' => 'Trainer']);
        $gen->enrol_user($this->trainer->id, $this->course->id, 'teacher');
        $this->reviewer = $gen->create_user();
        $gen->enrol_user($this->reviewer->id, $this->course->id, 'manager');
        test_local_repo::install($this->remote);
        $settings = ['changerepo' => test_local_repo::URL, 'changebase' => 'main', 'changepath' => 'courses',
            'changeapi' => 'https://api.github.example', 'changeghrepo' => 'acme/content',
            'changetokenenv' => 'COURSECODE_TEST_TOKEN',
            'changepreview' => 'Preview: make preview BRANCH={branch}'];
        foreach ($settings as $k => $v) {
            set_config($k, $v, 'local_coursecode');
        }
        putenv('COURSECODE_TEST_TOKEN=tok-123');
    }

    /**
     * Clear the token variable of the fixture.
     */
    protected function tearDown(): void {
        putenv('COURSECODE_TEST_TOKEN');
        \core\di::reset_container();
        parent::tearDown();
    }

    /**
     * The token comes only from the environment: a value left in the plugin config (old cli/settoken.php) is ignored.
     */
    public function test_token_env_only(): void {
        $this->assertSame('tok-123', request::token());
        set_config('changetoken', 'stored-secret', 'local_coursecode');
        putenv('COURSECODE_TEST_TOKEN');
        $this->assertSame('', request::token());
        // Only variables of this plugin: another secret of the process is never sent.
        putenv('OTHER_SECRET=db-pass');
        set_config('changetokenenv', 'OTHER_SECRET', 'local_coursecode');
        $this->assertSame('', request::token());
        putenv('OTHER_SECRET');
    }

    /**
     * The course module of an idnumber.
     *
     * @param string $idnumber activity idnumber
     * @return \cm_info
     */
    private function cm(string $idnumber): \cm_info {
        foreach (get_fast_modinfo($this->course)->get_cms() as $cm) {
            if ($cm->idnumber === $idnumber) {
                return $cm;
            }
        }
        $this->fail("no activity $idnumber");
    }

    /**
     * Content of a file on a branch of the remote.
     *
     * @param string $branch branch
     * @param string $rel path in the repository
     * @return string content
     */
    private function remote_file(string $branch, string $rel): string {
        return (new test_local_repo('', 'main', $this->remote))->git(['show', "$branch:$rel"]);
    }

    /**
     * Without the test double, accept still refuses a local remote: the https check is not bypassed in production.
     */
    public function test_accept_refuses_a_local_remote(): void {
        \core\di::reset_container();
        set_config('changerepo', $this->remote, 'local_coursecode');
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'x', 'click Save', 'click OK');
        try {
            request::accept($id, (int) $this->reviewer->id);
            $this->fail('a local remote must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('change_git', $e->errorcode);
            // Refused by the https-only check itself, before any git run (GIT_ALLOW_PROTOCOL would also say change_git).
            $this->assertStringContainsString('the remote must be an https URL', $e->getMessage());
        }
        $this->assertDirectoryDoesNotExist(\local_coursecode\change\repo::workdir(), 'no clone was attempted');
        $this->assertSame('open', $GLOBALS['DB']->get_field(request::TABLE, 'status', ['id' => $id]));
    }

    public function test_who_may_suggest(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $cm = $this->cm('cc-chg-welcome');
        $this->assertTrue(request::can_suggest($cm, (int) $this->trainer->id));
        $this->assertFalse(request::can_suggest($cm, (int) $student->id));
        $this->assertSame($this->course->id, source::target($this->course)->id);
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->trainer->id, $other->id, 'teacher');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $other->id]);
        $othercm = get_fast_modinfo($other)->get_cm($page->cmid);
        $this->assertFalse(request::can_suggest($othercm, (int) $this->trainer->id), 'a course without course files: no requests');
    }

    public function test_accept_creates_branch_commit_and_pull_request(): void {
        $cm = $this->cm('cc-chg-step-first-step');
        $id = request::create($cm, (int) $this->trainer->id, 'The menu is called Menu B since 8.6.', 'Menu A', 'Menu B');
        $this->assertSame('open', request::visible((int) $this->trainer->id)[$id]->status);
        \curl::mock_response(json_encode(['number' => 7, 'html_url' => 'https://github.example/acme/content/pull/7']));

        $r = request::accept($id, (int) $this->reviewer->id, 'Thanks');

        $this->assertSame('accepted', $r->status);
        $this->assertSame('https://github.example/acme/content/pull/7', $r->prurl);
        $this->assertSame(self::STEP, $r->sourcefile);
        $this->assertSame("change-request/$id-first-step", $r->branch);
        $this->assertSame(40, strlen($r->commitsha));
        $new = $this->remote_file($r->branch, 'courses/' . self::STEP);
        $this->assertSame("<!-- step: {title: First step, kind: lesson} -->\n<p>Go to Menu B and press Start.</p>", $new);
        $this->assertStringContainsString('Menu A', $this->remote_file('main', 'courses/' . self::STEP), 'main is untouched');
        $log = (new test_local_repo('', 'main', $this->remote))->git(['log', '-1', '--format=%an|%s', $r->branch]);
        $this->assertSame("Tina Trainer|Change request $id: First step", $log);
        $this->assertNull($r->lasterror);
    }

    public function test_pull_request_body_names_the_change_and_the_preview(): void {
        $cm = $this->cm('cc-chg-welcome');
        $id = request::create($cm, (int) $this->trainer->id, 'Wrong menu', 'Network & Security', 'Network');
        $r = $GLOBALS['DB']->get_record(request::TABLE, ['id' => $id]);
        $file = 'courses/cc-chg/activities/cc-chg-welcome.html';
        $body = request::pr_body($r, $this->course, $file, 'change-request/1-x', 'acme/content', (int) $this->reviewer->id);
        $this->assertStringContainsString('`courses/cc-chg/activities/cc-chg-welcome.html`', $body);
        $this->assertStringContainsString('> Wrong menu', $body);
        $this->assertStringContainsString('Tina Trainer', $body);
        $this->assertStringContainsString('Preview: make preview BRANCH=change-request/1-x', $body);
    }

    public function test_escaped_text_of_a_page_is_found(): void {
        $cm = $this->cm('cc-chg-welcome');
        $id = request::create($cm, (int) $this->trainer->id, 'Renamed', 'Network & Security', 'Network & Access');
        \curl::mock_response(json_encode(['html_url' => 'https://github.example/acme/content/pull/8']));
        $r = request::accept($id, (int) $this->reviewer->id);
        $content = $this->remote_file($r->branch, 'courses/cc-chg/activities/cc-chg-welcome.html');
        $this->assertSame("<p>Open Network &amp; Access, then click Save.</p>", $content);
    }

    public function test_existing_pull_request_is_reused(): void {
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'x', 'click Save', 'click Save and close');
        // LIFO: the POST gets the 422 body, the lookup the list.
        \curl::mock_response(json_encode([['html_url' => 'https://github.example/acme/content/pull/3']]));
        \curl::mock_response(json_encode(['message' => 'Validation Failed',
            'errors' => [['message' => 'A pull request already exists for acme:change-request/1-welcome.']]]));
        $this->assertSame('https://github.example/acme/content/pull/3', request::accept($id, (int) $this->reviewer->id)->prurl);
    }

    public function test_text_not_found_keeps_the_request_open(): void {
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'x', 'Menu Z', 'Menu Y');
        try {
            request::accept($id, (int) $this->reviewer->id);
            $this->fail('accept must fail');
        } catch (\moodle_exception $e) {
            $this->assertSame('change_notfound', $e->errorcode);
        }
        $r = $GLOBALS['DB']->get_record(request::TABLE, ['id' => $id]);
        $this->assertSame('open', $r->status);
        $this->assertNotEmpty($r->lasterror);
        // The reviewer corrects the text and accepts again.
        \curl::mock_response(json_encode(['html_url' => 'https://github.example/acme/content/pull/9']));
        $r = request::accept($id, (int) $this->reviewer->id, '', 'click Save', 'click Apply');
        $this->assertSame('accepted', $r->status);
        $this->assertNull($r->lasterror);
    }

    public function test_reject_needs_a_comment_and_only_reviewers_decide(): void {
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'Typo');
        try {
            request::reject($id, (int) $this->reviewer->id, ' ');
            $this->fail('reject without comment');
        } catch (\moodle_exception $e) {
            $this->assertSame('change_commentneeded', $e->errorcode);
        }
        try {
            request::reject($id, (int) $this->trainer->id, 'no');
            $this->fail('a trainer cannot decide');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        request::reject($id, (int) $this->reviewer->id, 'Not a typo');
        $r = request::visible((int) $this->trainer->id)[$id];
        $this->assertSame('rejected', $r->status);
        $this->assertSame('Not a typo', $r->reviewcomment);
        $this->expectException(\moodle_exception::class);
        request::accept($id, (int) $this->reviewer->id);
    }

    public function test_note_only_and_no_repository(): void {
        $note = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'The screenshot is blurry');
        $r = request::accept($note, (int) $this->reviewer->id);
        $this->assertSame(['accepted', '', ''], [$r->status, $r->branch, $r->prurl]);
        set_config('changerepo', '', 'local_coursecode');
        set_config('coursesdir', dirname($this->remote) . '/src/courses', 'local_coursecode');
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'x', 'click Save', 'click OK');
        $r = request::accept($id, (int) $this->reviewer->id);
        $this->assertSame(['accepted', '', 'cc-chg/activities/cc-chg-welcome.html'], [$r->status, $r->branch, $r->sourcefile]);
    }

    public function test_replace_once_only(): void {
        $this->assertSame("<!-- step: {title: X} -->\n<p>b</p>", source::replace("<!-- step: {title: X} -->\n<p>a</p>", 'a', 'b', true));
        $this->expectExceptionMessage('2');
        source::replace('<p>a a</p>', 'a', 'b', false);
    }

    public function test_who_sees_which_request(): void {
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $this->course->id, 'teacher');
        $mine = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'mine');
        $theirs = request::create($this->cm('cc-chg-welcome'), (int) $other->id, 'theirs');
        $this->assertSame([$mine], array_keys(request::visible((int) $this->trainer->id)));
        $this->assertEqualsCanonicalizing([$mine, $theirs], array_keys(request::visible((int) $this->reviewer->id)));
        $this->assertSame(2, request::open_count((int) $this->reviewer->id));
        $this->assertSame(0, request::open_count((int) $this->trainer->id));
    }

    /**
     * Deleting a course takes its change requests along; an orphan left from before is never listed.
     */
    public function test_deleted_course_takes_its_requests(): void {
        global $DB;
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'Typo');
        $orphan = (array) $DB->get_record(request::TABLE, ['id' => $id]);
        unset($orphan['id']);
        $orphan['courseid'] = -5;
        $DB->insert_record(request::TABLE, $orphan);
        $this->assertSame([$id], array_keys(request::visible((int) $this->reviewer->id)));
        delete_course($this->course, false);
        $this->assertFalse($DB->record_exists(request::TABLE, ['courseid' => $this->course->id]));
        $this->assertSame([], request::visible((int) $this->reviewer->id));
        $this->assertSame([], request::visible(get_admin()->id, 'open'));
    }

    /**
     * Anchor of words in an activity's content as the browser stores it.
     *
     * @param \cm_info $cm activity (a page)
     * @param string $exact words
     * @return array anchor
     */
    private function anchor_in(\cm_info $cm, string $exact): array {
        $html = $GLOBALS['DB']->get_field('page', 'content', ['id' => $cm->instance]);
        $chars = change\anchor::project($html)['chars'];
        $text = implode('', $chars);
        $this->assertNotFalse(strpos($text, $exact), "'$exact' is on the page");
        $i = mb_strlen(substr($text, 0, strpos($text, $exact)), 'UTF-8');
        $n = mb_strlen($exact, 'UTF-8');
        return change\anchor::clean(['type' => 'text', 'exact' => $exact,
            'prefix' => implode('', array_slice($chars, max(0, $i - 32), min($i, 32))),
            'suffix' => implode('', array_slice($chars, $i + $n, 32)), 'start' => $i]);
    }

    public function test_suggestion_on_the_page_is_applied_at_its_place(): void {
        $cm = $this->cm('cc-chg-step-first-step');
        $a = $this->anchor_in($cm, 'Menu A and press');
        $id = request::create($cm, (int) $this->trainer->id, '', 'Menu A and press', 'Menu B and press', 0, $a);
        $stored = $GLOBALS['DB']->get_record(request::TABLE, ['id' => $id]);
        $this->assertSame($a, request::anchor_of($stored));
        $this->assertSame(request::content_hash($cm), $stored->contenthash);
        $this->assertSame(40, strlen($stored->contenthash));
        $this->assertSame([$id], array_keys(request::open_on((int) $cm->id)));
        \curl::mock_response(json_encode(['html_url' => 'https://github.example/acme/content/pull/11']));
        $r = request::accept($id, (int) $this->reviewer->id);
        $this->assertSame('accepted', $r->status);
        $want = "<!-- step: {title: First step, kind: lesson} -->\n<p>Go to Menu B and press Start.</p>";
        $this->assertSame($want, $this->remote_file($r->branch, 'courses/' . self::STEP));
    }

    public function test_changed_text_needs_a_manual_edit_and_is_accepted_by_hand(): void {
        $cm = $this->cm('cc-chg-step-first-step');
        $a = $this->anchor_in($cm, 'press Start');
        // The words changed in the course files since the suggestion was made (the run still shows them).
        $a['exact'] = 'press Begin';
        $id = request::create($cm, (int) $this->trainer->id, 'Rename', 'press Begin', 'press Go', 0, $a);
        try {
            request::accept($id, (int) $this->reviewer->id);
            $this->fail('accept must not guess');
        } catch (\moodle_exception $e) {
            $this->assertSame('change_needsedit', $e->errorcode);
        }
        $r = $GLOBALS['DB']->get_record(request::TABLE, ['id' => $id]);
        $this->assertSame(['open', 1], [$r->status, (int) $r->needsedit]);
        $this->assertStringContainsString('no longer in the file', $r->lasterror);
        set_config('coursesdir', dirname($this->remote) . '/src/courses', 'local_coursecode');
        $r = request::accept($id, (int) $this->reviewer->id, 'Done in the editor', null, null, true);
        $this->assertSame(['accepted', '', self::STEP], [$r->status, $r->branch, $r->sourcefile]);
    }

    public function test_block_suggestion_is_a_note_and_reviewers_see_markers(): void {
        $cm = $this->cm('cc-chg-welcome');
        $a = change\anchor::clean(['type' => 'block', 'kind' => 'image', 'index' => 0, 'hash' => '1a2b3c4d',
            'label' => 'Login form']);
        $id = request::create($cm, (int) $this->trainer->id, 'The screenshot shows 8.5', '', '', 0, $a);
        $this->assertTrue(request::can_review($cm, (int) $this->reviewer->id));
        $this->assertFalse(request::can_review($cm, (int) $this->trainer->id));
        $r = request::accept($id, (int) $this->reviewer->id);
        $this->assertSame(['accepted', ''], [$r->status, $r->branch]);
        $this->assertSame('image', request::anchor_of($r)['kind']);
    }

    public function test_screenshot_upload_is_an_image_only(): void {
        $cm = $this->cm('cc-chg-welcome');
        $id = request::create($cm, (int) $this->trainer->id, 'Shot');
        $png = make_request_directory() . '/shot.png';
        $img = imagecreatetruecolor(4, 4);
        imagepng($img, $png);
        request::attach_screenshot($id, (int) $this->course->id, $png, 'my shot.png');
        $ctxid = \context_course::instance($this->course->id)->id;
        $files = get_file_storage()->get_area_files($ctxid, 'local_coursecode', request::AREA, $id, 'id', false);
        $this->assertSame(['my shot.png'], array_values(array_map(fn($f) => $f->get_filename(), $files)));
        $txt = make_request_directory() . '/x.png';
        file_put_contents($txt, 'not an image');
        $this->expectExceptionMessage('PNG, JPEG, GIF or WebP');
        request::attach_screenshot($id, (int) $this->course->id, $txt, 'x.png');
    }

    public function test_privacy_export_and_delete(): void {
        $ctx = \context_course::instance($this->course->id);
        $id = request::create($this->cm('cc-chg-welcome'), (int) $this->trainer->id, 'Typo here');
        request::reject($id, (int) $this->reviewer->id, 'No');
        $keep = request::create($this->cm('cc-chg-welcome'), (int) $this->reviewer->id, 'Own note');
        $ids = privacy\provider::get_contexts_for_userid((int) $this->trainer->id)->get_contextids();
        $this->assertContains((int) $ctx->id, array_map('intval', $ids));
        $ids = privacy\provider::get_contexts_for_userid((int) $this->reviewer->id)->get_contextids();
        $this->assertContains((int) $ctx->id, array_map('intval', $ids));
        $list = new \core_privacy\local\request\approved_contextlist($this->trainer, 'local_coursecode', [$ctx->id]);
        privacy\provider::export_user_data($list);
        $data = \core_privacy\local\request\writer::with_context($ctx)->get_data([get_string('change_title', 'local_coursecode')]);
        $this->assertSame('Typo here', $data->requests[0]['note']);
        privacy\provider::delete_data_for_user($list);
        $this->assertFalse($GLOBALS['DB']->record_exists(request::TABLE, ['id' => $id]));
        $this->assertTrue($GLOBALS['DB']->record_exists(request::TABLE, ['id' => $keep]));
        $list = new \core_privacy\local\request\approved_contextlist($this->reviewer, 'local_coursecode', [$ctx->id]);
        privacy\provider::delete_data_for_user($list);
        $this->assertSame(0, $GLOBALS['DB']->count_records(request::TABLE));
    }
}
