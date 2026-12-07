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

use local_blueprint\model;
use local_blueprint\upstream;

/**
 * Tests of the template and module folders as units.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(units::class)]
final class units_test extends \advanced_testcase {
    /**
     * A template version made in Moodle becomes a folder name; a version from a crafted idnumber ('..', a
     * separator, no -template-) or a symlink out of the product folder never becomes a path.
     */
    public function test_new_units_skips_traversal_version(): void {
        $this->resetAfterTest();
        $dir = make_request_directory();
        make_writable_directory("$dir/x/1.0");
        file_put_contents("$dir/x/runs.yaml", "runs: {}\n");
        file_put_contents("$dir/x/1.0/course.yaml", "idnumber: demo-x\nshortname: X\nfullname: X\nsections: []\n");
        $outside = make_request_directory();
        symlink($outside, "$dir/x/9.9");
        symlink("$outside/not-yet", "$dir/x/9.8");  // dangling: could point outside once created
        $cat = $this->getDataGenerator()->create_category(['name' => upstream::TEMPLATES]);
        foreach (
            ['demo-x-template-2.0', 'demo-x-template-..', 'demo-x-template-../../etc', 'demo-x-1.0',
                'demo-x-template-9.9', 'demo-x-template-9.8', "demo-x-template-3.0\n", 'other-template-2.1',
                'demo-x-template-runs.yaml', 'demo-x-template-2.2-template-1.0'] as $idn
        ) {
            $c = $this->getDataGenerator()->create_course(['category' => $cat->id, 'idnumber' => $idn]);
            model::save_state((int) $c->id, ['from' => 'demo-x-template-1.0']);
        }

        $new = array_filter(units::all($dir, '', true), fn($u) => isset($u['src']));

        // 2.2-template-1.0 is a new folder of that name (read as templates::choices() reads it), never the existing 1.0.
        $this->assertSame(
            ['demo-x-template-2.0', 'demo-x-template-2.2-template-1.0'],
            array_values(array_column($new, 'idnumber'))
        );
        $this->assertSame("$dir/x/2.0", reset($new)['dir']);
        $this->assertFalse(upstream::version_ok('..'));
        $this->assertFalse(upstream::version_ok('a/b'));
        $this->assertFalse(upstream::version_ok('1..2'));
        $this->assertFalse(upstream::version_ok("2.0\n"));
        $this->assertNull(upstream::subpath("$dir/x", '9.8'));
        $this->assertTrue(upstream::version_ok('8.6'));
    }

    /**
     * The product filter is one folder name taken literally: no glob pattern, no path, no traversal.
     */
    public function test_product_filter_is_one_literal_folder(): void {
        $this->resetAfterTest();
        $dir = make_request_directory();
        foreach (['x', 'y', 'x*'] as $p) {
            make_writable_directory("$dir/$p/1.0");
            file_put_contents("$dir/$p/runs.yaml", "runs: {}\n");
            file_put_contents("$dir/$p/1.0/course.yaml", "idnumber: demo-$p\nshortname: S\nfullname: F\nsections: []\n");
        }
        $idns = fn(string $f) => array_values(array_column(units::all($dir, $f), 'idnumber'));
        $this->assertSame(['demo-x-template-1.0'], $idns('x'));
        $this->assertSame(['demo-x*-template-1.0'], $idns('x*'));
        foreach (['*', '?', '[xy]', '../' . basename($dir) . '/x', 'x/1.0', '.', '..', "x\0", 'none'] as $bad) {
            $this->assertSame([], $idns($bad), $bad);
        }
        $this->assertCount(3, $idns(''));
    }

    /**
     * The Templates category is found by its id number; an older one found by name is read, and adopted on the write
     * path; a same-named category with another id number is never taken.
     */
    public function test_category_by_idnumber(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $foreign = $gen->create_category(['name' => upstream::TEMPLATES, 'idnumber' => 'someone-else']);
        $this->assertNull(units::category(upstream::TEMPLATES));
        $old = $gen->create_category(['name' => upstream::TEMPLATES]);
        $this->assertSame((int) $old->id, units::category(upstream::TEMPLATES));
        $this->assertSame('', (string) \core_course_category::get($old->id, MUST_EXIST, true)->idnumber, 'read never writes');
        $this->assertSame((int) $old->id, units::category(upstream::TEMPLATES, true));
        $this->assertSame('coursecode-templates', \core_course_category::get($old->id, MUST_EXIST, true)->idnumber);
        \core_course_category::get($old->id, MUST_EXIST, true)->update(['name' => 'Renamed']);
        $this->assertSame((int) $old->id, units::category(upstream::TEMPLATES));
        $made = units::category(upstream::MODULES, true);
        $this->assertSame('coursecode-modules', \core_course_category::get($made, MUST_EXIST, true)->idnumber);
        $this->assertNotSame((int) $foreign->id, $made);
    }
}
