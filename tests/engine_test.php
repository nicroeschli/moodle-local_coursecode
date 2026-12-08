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

/**
 * Tests of the course engine: push builds the course, pull is deterministic and round-trips, conflicts are refused.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(engine::class)]
final class engine_test extends \advanced_testcase {
    /** @var string Unit folder of the fixture course. */
    private string $dir;

    /** @var array Log lines of the last engine call: [action, text]. */
    private array $log = [];

    /**
     * Fixture: a course folder with two sections, a page, a label and a book.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $root = make_request_directory();
        $this->dir = "$root/cc-test";
        $files = [
            'course.yaml' => "coursecode: true\nidnumber: cc-test\nshortname: CC-TEST\nfullname: Course code test\n"
                . "category: Course code tests\nformat: topics\nsections:\n"
                . "  - key: intro\n    title: Introduction\n    summary: sections/intro.html\n    activities:\n"
                . "      - type: page\n        idnumber: cc-test-welcome\n        name: Welcome\n"
                . "        content: activities/cc-test-welcome.html\n"
                . "      - type: label\n        idnumber: cc-test-note\n        content: activities/cc-test-note.html\n"
                . "  - key: more\n    title: More\n    activities:\n"
                . "      - type: book\n        idnumber: cc-test-book\n        name: Handbook\n        chapters:\n"
                . "          - title: One\n            content: activities/cc-test-book/01.html\n",
            'sections/intro.html' => '<p>What this course is about.</p>',
            'activities/cc-test-welcome.html' => '<h2>Welcome</h2><p>First page.</p>',
            'activities/cc-test-note.html' => '<p>A label.</p>',
            'activities/cc-test-book/01.html' => '<p>Chapter one.</p>',
        ];
        $this->write($files);
    }

    /**
     * Write files into the unit folder.
     *
     * @param array $files relative path => content
     */
    private function write(array $files): void {
        foreach ($files as $rel => $content) {
            make_writable_directory(dirname("{$this->dir}/$rel"));
            file_put_contents("{$this->dir}/$rel", $content);
        }
    }

    /**
     * Log callback for the engine.
     *
     * @return callable
     */
    private function say(): callable {
        return function (string $what, string $text = '') {
            $this->log[] = [$what, $text];
        };
    }

    /**
     * Push the fixture unit.
     *
     * @return array result of engine::push()
     */
    private function push(): array {
        $this->log = [];
        return engine::push(engine::unit($this->dir), [], $this->say());
    }

    /**
     * Pull the fixture unit.
     *
     * @return array result of engine::pull()
     */
    private function pull(): array {
        return engine::pull(engine::unit($this->dir), dirname($this->dir));
    }

    public function test_push_builds_the_course(): void {
        global $DB;
        $r = $this->push();
        $this->assertSame([], $r['conflicts']);
        $course = $DB->get_record('course', ['idnumber' => 'cc-test'], '*', MUST_EXIST);
        $this->assertSame('CC-TEST', $course->shortname);
        $modinfo = get_fast_modinfo($course);
        $this->assertSame('Introduction', get_section_name($course, $modinfo->get_section_info(1)));
        $this->assertSame('More', get_section_name($course, $modinfo->get_section_info(2)));
        $page = $DB->get_record('page', ['course' => $course->id], '*', MUST_EXIST);
        $this->assertSame('Welcome', $page->name);
        $this->assertStringContainsString('First page.', $page->content);
        $this->assertSame(1, $DB->count_records('book_chapters', ['bookid' => $DB->get_field(
            'book',
            'id',
            ['course' => $course->id]
        )]));
    }

    public function test_second_push_changes_nothing(): void {
        $this->push();
        $this->push();
        $writes = array_filter($this->log, fn($l) => in_array($l[0], ['create', 'update', 'delete'], true));
        $this->assertSame([], array_values($writes));
    }

    public function test_pull_is_deterministic_and_round_trips(): void {
        $this->push();
        $one = $this->pull();
        $this->assertSame([], $one['conflicts']);
        $this->assertSame($one, $this->pull());
        // Written back, the pulled files are the course: the next pull has nothing to write, a push nothing to change.
        $files = [];
        foreach ($one['files'] as $rel => $content) {
            $files[substr($rel, strlen('cc-test/'))] = $content;
        }
        $this->write($files);
        $this->assertSame([], $this->pull()['files']);
        $this->push();
        $writes = array_filter($this->log, fn($l) => in_array($l[0], ['create', 'update', 'delete'], true));
        $this->assertSame([], array_values($writes));
    }

    /**
     * A repo folder with a trailing slash gives the same units and paths (no file of the unit to delete).
     */
    public function test_trailing_slash_gives_identical_paths(): void {
        $this->push();
        $root = dirname($this->dir);
        $this->assertSame(engine::units($root), engine::units("$root/"));
        $plain = engine::pull(engine::unit($this->dir), $root);
        $slash = engine::pull(engine::unit($this->dir), "$root/");
        $this->assertSame($plain, $slash);
        $this->assertSame([], $slash['delete']);
    }

    public function test_edit_in_moodle_is_pulled(): void {
        global $DB;
        $this->push();
        $DB->set_field('page', 'content', '<p>Changed in Moodle.</p>', ['name' => 'Welcome']);
        $r = $this->pull();
        $this->assertSame([], $r['conflicts']);
        $this->assertSame('<p>Changed in Moodle.</p>', trim($r['files']['cc-test/activities/cc-test-welcome.html']));
    }

    /**
     * Two activities made in Moodle with the same name get different idnumbers on pull.
     */
    public function test_pull_names_same_named_new_activities_apart(): void {
        global $DB;
        $this->push();
        $course = $DB->get_record('course', ['idnumber' => 'cc-test'], '*', MUST_EXIST);
        $a = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Extra', 'section' => 1]);
        $b = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'name' => 'Extra', 'section' => 1]);
        $DB->set_field_select('course_modules', 'idnumber', '', 'id IN (?, ?)', [$a->cmid, $b->cmid]);
        $this->pull();
        $ids = [$DB->get_field('course_modules', 'idnumber', ['id' => $a->cmid]),
            $DB->get_field('course_modules', 'idnumber', ['id' => $b->cmid])];
        $this->assertNotSame('', $ids[0]);
        $this->assertNotSame($ids[0], $ids[1]);
    }

    public function test_both_sides_changed_is_a_conflict(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        $DB->set_field('page', 'content', '<p>Changed in Moodle.</p>', ['name' => 'Welcome']);
        $this->write(['activities/cc-test-welcome.html' => '<p>Changed in Git.</p>']);
        $r = $this->push();
        $this->assertNotEmpty($r['conflicts']);
        $this->assertSame('<p>Changed in Moodle.</p>', $DB->get_field('page', 'content', ['name' => 'Welcome']));
        $this->assertNotEmpty($this->pull()['conflicts']);
    }

    /**
     * Moodle hash of a section of the fixture course now.
     *
     * @param string $key section key
     * @return string hash
     */
    private function moodle_hash(string $key): string {
        global $DB;
        $course = $DB->get_record('course', ['idnumber' => 'cc-test'], '*', MUST_EXIST);
        $state = \local_blueprint\model::state((int) $course->id);
        return \local_blueprint\model::hash(\local_blueprint\model::course_model($course, $state['layout'])['sections'][$key] ?? null);
    }

    /**
     * Store write-ahead marks as a push that died after the mark would leave them.
     *
     * @param array $marks key => ['pre' => hash, 'target' => hash] (or a legacy 1)
     */
    private function mark(array $marks): void {
        global $DB;
        $id = (int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']);
        \local_blueprint\model::save_state($id, \local_blueprint\model::state($id) + ['writing' => $marks]);
    }

    /**
     * Sync state of the fixture course.
     *
     * @return array state
     */
    private function state(): array {
        global $DB;
        return \local_blueprint\model::state((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']));
    }

    public function test_interrupted_push_never_landed_is_written_again(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        // Died after the mark, before the write: Moodle still has the pre-write content (also a legacy mark).
        $this->write(['activities/cc-test-welcome.html' => '<p>New in Git.</p>']);
        $this->mark(['intro' => ['pre' => $this->moodle_hash('intro'), 'target' => 'unknown']]);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertSame('<p>New in Git.</p>', $DB->get_field('page', 'content', ['name' => 'Welcome']));
        $this->assertArrayNotHasKey('writing', $this->state());
        $this->write(['activities/cc-test-welcome.html' => '<p>Newer.</p>']);
        $this->mark(['intro' => 1]);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertSame('<p>Newer.</p>', $DB->get_field('page', 'content', ['name' => 'Welcome']));
    }

    public function test_landed_write_is_not_a_conflict(): void {
        $this->push();
        engine::record(engine::unit($this->dir));
        $pre = $this->moodle_hash('intro');
        $this->write(['activities/cc-test-welcome.html' => '<p>New in Git.</p>']);
        $this->push();
        // Died after the write, before the new base: base is the old one, Moodle at the target.
        $state = $this->state();
        $state['base']['intro'] = $pre;
        $id = (int) $GLOBALS['DB']->get_field('course', 'id', ['idnumber' => 'cc-test']);
        \local_blueprint\model::save_state($id, $state);
        $this->mark(['intro' => ['pre' => $pre, 'target' => $this->moodle_hash('intro')]]);
        // The repo moved on since the crash: only the mark's target can tell that the write landed.
        $this->write(['activities/cc-test-welcome.html' => '<p>Newer in Git.</p>']);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertSame('<p>Newer in Git.</p>', $GLOBALS['DB']->get_field('page', 'content', ['name' => 'Welcome']));
        $this->assertSame($this->moodle_hash('intro'), $this->state()['base']['intro']);
        $this->assertArrayNotHasKey('writing', $this->state());
    }

    /**
     * A crash, then an edit in Moodle, then a push: a conflict (the edit is never overwritten), the mark stays and
     * blocks pulls until both sides match.
     */
    public function test_crash_then_moodle_edit_is_a_conflict_not_an_overwrite(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        $this->write(['activities/cc-test-welcome.html' => '<p>New in Git.</p>']);
        $this->mark(['intro' => ['pre' => $this->moodle_hash('intro'), 'target' => 'never-reached']]);
        $DB->set_field('page', 'content', '<p>Edited after the crash.</p>', ['name' => 'Welcome']);
        rebuild_course_cache((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']), true);
        $r = $this->push();
        $this->assertCount(1, $r['conflicts']);
        $this->assertStringContainsString('interrupted push', $r['conflicts'][0]);
        $this->assertSame('<p>Edited after the crash.</p>', $DB->get_field('page', 'content', ['name' => 'Welcome']));
        $this->assertArrayHasKey('intro', $this->state()['writing'], 'the mark survives the conflict');
        $this->assertNotEmpty($this->push()['conflicts'], 'still a conflict on the next push');
        $pull = $this->pull();
        $this->assertNotEmpty($pull['conflicts']);
        $this->assertSame([], $pull['files'], 'pull blocked while the mark exists');
        // The author takes Moodle's text into the repo: in sync, record settles the mark.
        $this->write(['activities/cc-test-welcome.html' => '<p>Edited after the crash.</p>']);
        engine::record(engine::unit($this->dir));
        $this->assertArrayNotHasKey('writing', $this->state());
        $this->assertSame([], $this->pull()['conflicts']);
    }

    /**
     * Pull --take-moodle is the way out of a stuck mark: the marked section comes from Moodle as it is, the
     * other sections are pulled as usual, and record drops the mark once the files are written.
     */
    public function test_take_moodle_pull_settles_a_stuck_mark(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        $this->write(['activities/cc-test-welcome.html' => '<p>New in Git.</p>']);
        $this->mark(['intro' => ['pre' => $this->moodle_hash('intro'), 'target' => 'never-reached']]);
        $DB->set_field('page', 'content', '<p>Edited after the crash.</p>', ['name' => 'Welcome']);
        rebuild_course_cache((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']), true);
        $this->assertNotEmpty($this->push()['conflicts']);
        $this->assertStringContainsString('--take-moodle', $this->pull()['conflicts'][0]);
        $r = engine::pull(engine::unit($this->dir), dirname($this->dir), true);
        $this->assertSame([], $r['conflicts']);
        $this->assertSame('<p>Edited after the crash.</p>', trim($r['files']['cc-test/activities/cc-test-welcome.html']));
        $this->assertArrayHasKey('intro', $this->state()['writing'], 'the mark stays until the files are written');
        $files = [];
        foreach ($r['files'] as $rel => $content) {
            $files[substr($rel, strlen('cc-test/'))] = $content;
        }
        $this->write($files);
        engine::record(engine::unit($this->dir));
        $this->assertArrayNotHasKey('writing', $this->state());
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertSame([], $this->pull()['conflicts']);
    }

    public function test_multi_key_crash(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        $pre = ['intro' => $this->moodle_hash('intro'), 'more' => $this->moodle_hash('more')];
        // intro landed (pushed), more never written.
        $this->write(['activities/cc-test-welcome.html' => '<p>Intro new.</p>']);
        $this->push();
        $state = $this->state();
        $state['base']['intro'] = $pre['intro'];
        \local_blueprint\model::save_state((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']), $state);
        $this->write(['activities/cc-test-book/01.html' => '<p>Chapter new.</p>']);
        $this->mark(['intro' => ['pre' => $pre['intro'], 'target' => $this->moodle_hash('intro')],
            'more' => ['pre' => $pre['more'], 'target' => 'not-yet']]);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertStringContainsString('Chapter new.', $DB->get_field('book_chapters', 'content', ['title' => 'One']));
        $this->assertArrayNotHasKey('writing', $this->state());
        // Same crash, but more was edited in Moodle since: only more conflicts and keeps its mark; intro's is settled.
        $this->write(['activities/cc-test-book/01.html' => '<p>Chapter newer.</p>',
            'activities/cc-test-welcome.html' => '<p>Intro after the crash.</p>']);
        $state = $this->state();
        $state['base']['intro'] = 'old-base';
        \local_blueprint\model::save_state((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']), $state);
        $this->mark(['intro' => ['pre' => 'x', 'target' => $this->moodle_hash('intro')],
            'more' => ['pre' => $this->moodle_hash('more'), 'target' => 'not-yet']]);
        $DB->set_field('book_chapters', 'content', '<p>Edited in Moodle.</p>', ['title' => 'One']);
        rebuild_course_cache((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']), true);
        $r = $this->push();
        $this->assertCount(1, $r['conflicts']);
        $this->assertStringContainsString('section more', $r['conflicts'][0]);
        $this->assertSame(['more'], array_keys($this->state()['writing']));
        // intro landed by its target (the repo differs from it now): the conflict return still stores its new base.
        $this->assertSame($this->moodle_hash('intro'), $this->state()['base']['intro']);
    }

    /**
     * A module course (module:wel) and the fixture unit referencing it after its own sections.
     *
     * @param string $text the module page's content
     */
    private function with_module(string $text): void {
        $mod = dirname($this->dir) . '/module-wel';
        foreach (
            ['course.yaml' => "coursecode: true\nidnumber: module-wel\nshortname: MOD-WEL\nfullname: Module wel\n"
            . "category: Course code tests\nformat: topics\nsections:\n  - key: module:wel\n    title: Welcome module\n"
            . "    activities:\n      - type: page\n        idnumber: mod-wel-page\n        name: Module page\n"
            . "        content: activities/mod-wel-page.html\n", 'activities/mod-wel-page.html' => $text] as $rel => $c
        ) {
            make_writable_directory(dirname("$mod/$rel"));
            file_put_contents("$mod/$rel", $c);
        }
        $this->assertSame([], engine::push(engine::unit($mod), [], $this->say())['conflicts']);
        $yaml = file_get_contents("{$this->dir}/course.yaml");
        if (!str_contains($yaml, 'module: wel')) {
            file_put_contents("{$this->dir}/course.yaml", $yaml . "  - module: wel\n");
        }
    }

    /**
     * A mark on a module copy never deadlocks (modern or legacy, Moodle anywhere): the copy follows its
     * module, and record settles such a mark too.
     */
    public function test_mark_on_module_copy_never_blocks(): void {
        global $DB;
        $this->with_module('<p>Module V1.</p>');
        $this->assertSame([], $this->push()['conflicts']);
        // Crash while writing V2; the module moved on to V3; Moodle's copy is at none of the mark's hashes.
        $this->with_module('<p>Module V3.</p>');
        $this->mark(['module:wel' => ['pre' => 'v1-was-elsewhere', 'target' => 'v2-never-reached']]);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertArrayNotHasKey('writing', $this->state());
        $course = (int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']);
        $this->assertSame('<p>Module V3.</p>', trim($DB->get_field('page', 'content', ['course' => $course, 'name' => 'Module page'])));
        // Legacy mark on the copy: same.
        $this->mark(['module:wel' => 1]);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertArrayNotHasKey('writing', $this->state());
        // record is the operator's way out for such a mark, without a push.
        $this->mark(['module:wel' => ['pre' => 'a', 'target' => 'b'], 'gone' => 1]);
        engine::record(engine::unit($this->dir));
        $this->assertArrayNotHasKey('writing', $this->state());
        $this->assertSame([], $this->pull()['conflicts']);
    }

    /**
     * A legacy mark (no hashes) on a section that never existed in Moodle is written again, not a conflict;
     * on a section edited in Moodle away from its base it is a conflict that record settles once both sides match.
     */
    public function test_legacy_mark_on_new_section_and_on_edited_section(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        $this->write(['course.yaml' => file_get_contents("{$this->dir}/course.yaml")
            . "  - key: extra\n    title: Extra\n    summary: sections/extra.html\n",
            'sections/extra.html' => '<p>Extra section.</p>']);
        $this->mark(['extra' => 1]);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertArrayNotHasKey('writing', $this->state());
        $this->assertNotSame('absent', $this->moodle_hash('extra'));
        // Legacy mark, Moodle edited away from the base: conflict, record settles it once the repo takes the edit.
        engine::record(engine::unit($this->dir));
        $this->mark(['intro' => 1]);
        $DB->set_field('page', 'content', '<p>Edited.</p>', ['name' => 'Welcome']);
        rebuild_course_cache((int) $DB->get_field('course', 'id', ['idnumber' => 'cc-test']), true);
        $this->assertCount(1, $this->push()['conflicts']);
        $this->write(['activities/cc-test-welcome.html' => '<p>Edited.</p>']);
        engine::record(engine::unit($this->dir));
        $this->assertArrayNotHasKey('writing', $this->state());
    }

    /**
     * A push dies right after creating a new section, a trainer renames it, the next push reports a conflict
     * instead of creating a second section.
     */
    public function test_new_section_crash_then_rename_is_a_conflict_not_a_duplicate(): void {
        global $DB;
        $this->push();
        engine::record(engine::unit($this->dir));
        $this->write(['course.yaml' => file_get_contents("{$this->dir}/course.yaml")
            . "  - key: extra\n    title: Extra\n    summary: sections/extra.html\n",
            'sections/extra.html' => '<p>Extra section.</p>']);
        $die = function (string $what, string $text = '') {
            throw new \coding_exception("died at $what $text");
        };
        try {
            engine::push(engine::unit($this->dir), [], $die);
            $this->fail('the push should have died');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('died at', $e->getMessage());
        }
        $course = $DB->get_record('course', ['idnumber' => 'cc-test'], '*', MUST_EXIST);
        $count = $DB->count_records('course_sections', ['course' => $course->id]);
        $sid = array_search('extra', $this->state()['layout'], true);
        $this->assertNotFalse($sid, 'the new section is mapped before anything else is written');
        $fresh = $DB->get_record('course_sections', ['id' => $sid]);
        $DB->set_field('course_sections', 'name', 'Renamed by a trainer', ['id' => $sid]);
        $DB->set_field('course_sections', 'summary', '<p>Trainer text.</p>', ['id' => $sid]);
        rebuild_course_cache($course->id, true);
        $r = $this->push();
        $this->assertCount(1, $r['conflicts']);
        $this->assertStringContainsString('section extra', $r['conflicts'][0]);
        $this->assertSame($count, $DB->count_records('course_sections', ['course' => $course->id]), 'no duplicate');
        $this->assertSame('Renamed by a trainer', $DB->get_field('course_sections', 'name', ['id' => $sid]));
        // Untouched after the crash: written again (pre-write = the empty new section).
        $DB->set_field('course_sections', 'name', $fresh->name, ['id' => $sid]);
        $DB->set_field('course_sections', 'summary', $fresh->summary, ['id' => $sid]);
        rebuild_course_cache($course->id, true);
        $this->assertSame([], $this->push()['conflicts']);
        $this->assertSame('Extra', $DB->get_field('course_sections', 'name', ['id' => $sid]));
        $this->assertSame($count, $DB->count_records('course_sections', ['course' => $course->id]));
    }

    public function test_sync_lock_is_released(): void {
        $this->assertSame(1, \local_blueprint\model::with_course_lock(5, fn() => 1, 1));
        try {
            \local_blueprint\model::with_course_lock(5, fn() => throw new \coding_exception('inside'), 1);
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('inside', $e->getMessage());
        }
        $this->assertSame(2, \local_blueprint\model::with_course_lock(5, fn() => 2, 1), 'released after an exception');
    }

    public function test_slug(): void {
        $this->assertSame('uber-die-grenze', engine::slug('Über die Grenze!'));
        $this->assertSame('x', engine::slug('???'));
    }
}
