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

use local_coursecode\local\state;

/**
 * A copy of a course (backup and restore) keeps the build state of its activities.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_coursecode_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_coursecode_plugin::class)]
final class backup_test extends \advanced_testcase {
    public function test_copy_keeps_build_state(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $built = $gen->create_module('page', ['course' => $course->id, 'idnumber' => 'built']);
        $plain = $gen->create_module('page', ['course' => $course->id, 'idnumber' => 'plain']);
        $repo = make_request_directory();
        make_writable_directory("$repo/units/u1");
        set_config('coursesdir', $repo, 'local_coursecode');
        $src = json_encode(['adef' => ['type' => 'quiz', 'idnumber' => 'built'], 'dir' => "$repo/units/u1"]);
        $evil = $gen->create_module('page', ['course' => $course->id, 'idnumber' => 'evil']);
        state::set('cm', (int) $evil->cmid, 'src', json_encode(['adef' => ['type' => 'resource', 'idnumber' => 'evil',
            'files' => 'config.php'], 'dir' => $CFG->dirroot]), 0, (int) $course->id);
        state::set('cm', (int) $built->cmid, 'fp', 'fp-1', 0, (int) $course->id);
        state::set('cm', (int) $built->cmid, 'src', $src, 0, (int) $course->id);

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();
        $newid = (int) \restore_dbops::create_new_course('Copy', 'COPY-' . $course->id, $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $cmid = (int) $DB->get_field('course_modules', 'id', ['course' => $newid, 'idnumber' => 'built'], MUST_EXIST);
        $this->assertNotSame((int) $built->cmid, $cmid);
        $this->assertSame('fp-1', state::get('cm', $cmid, 'fp'));
        $this->assertSame($src, state::get('cm', $cmid, 'src'));
        $this->assertSame($newid, (int) $DB->get_field('local_coursecode_cm', 'courseid', ['cmid' => $cmid, 'name' => 'fp']));
        // A source that points outside the course repository is not restored.
        $evilcopy = (int) $DB->get_field('course_modules', 'id', ['course' => $newid, 'idnumber' => 'evil'], MUST_EXIST);
        $this->assertNull(state::get('cm', $evilcopy, 'src'));
        $other = (int) $DB->get_field('course_modules', 'id', ['course' => $newid, 'idnumber' => 'plain'], MUST_EXIST);
        $this->assertSame([], $DB->get_records('local_coursecode_cm', ['cmid' => $other]));
        // The original keeps its own rows.
        $this->assertSame('fp-1', state::get('cm', (int) $built->cmid, 'fp'));
    }

    public function test_duplicate_in_same_course_gets_no_build_state(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id, 'idnumber' => 'built']);
        state::set('cm', (int) $page->cmid, 'fp', 'fp-1', 0, (int) $course->id);
        state::set('cm', (int) $page->cmid, 'src', '{"adef":{},"dir":"u"}', 0, (int) $course->id);
        $copy = duplicate_module($course, get_fast_modinfo($course)->get_cm($page->cmid));
        $this->assertNotNull($copy);
        $this->assertSame([], $DB->get_records('local_coursecode_cm', ['cmid' => $copy->id]));
        $this->assertSame('fp-1', state::get('cm', (int) $page->cmid, 'fp'));
    }

    /**
     * A user without local/blueprint:manage (an editing teacher) restores a same-site copy: the fingerprint comes
     * along, the build source does not, even when it points inside the course repository.
     */
    public function test_restore_without_manage_drops_source(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $built = $gen->create_module('page', ['course' => $course->id, 'idnumber' => 'built']);
        $repo = make_request_directory();
        make_writable_directory("$repo/units/u1");
        set_config('coursesdir', $repo, 'local_coursecode');
        $src = json_encode(['adef' => ['type' => 'quiz', 'idnumber' => 'built'], 'dir' => "$repo/units/u1"]);
        state::set('cm', (int) $built->cmid, 'fp', 'fp-1', 0, (int) $course->id);
        state::set('cm', (int) $built->cmid, 'src', $src, 0, (int) $course->id);
        $this->assertFalse(has_capability('local/blueprint:manage', \context_system::instance(), $teacher));

        $this->setUser($teacher);
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $teacher->id
        );
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();
        $newid = (int) \restore_dbops::create_new_course('Copy', 'COPY-' . $course->id, $course->category);
        $gen->role_assign('editingteacher', $teacher->id, \context_course::instance($newid)->id);
        $rc = new \restore_controller(
            $backupid,
            $newid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $teacher->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();

        $cmid = (int) $DB->get_field('course_modules', 'id', ['course' => $newid, 'idnumber' => 'built'], MUST_EXIST);
        $this->assertSame('fp-1', state::get('cm', $cmid, 'fp'));
        $this->assertNull(state::get('cm', $cmid, 'src'));
    }
}
