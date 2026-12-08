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

use local_coursecode\health\content;
use local_coursecode\health\links;
use local_coursecode\health\page;
use local_coursecode\health\registry;

/**
 * Tests of the content health page: static HTML checks, the link check (fake requests), this plugin's signals per
 * course, the report order, the CSV and who sees which courses.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(content::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(links::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(registry::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(page::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_coursecode\coursecode\health::class)]
final class health_test extends \advanced_testcase {
    /**
     * Issues of this plugin's provider only (other installed plugins add their own).
     *
     * @param \stdClass $course course
     * @return array signal => [detail]
     */
    private function own(\stdClass $course): array {
        $out = [];
        foreach (registry::course($course)['issues'] as $i) {
            if ($i['component'] === 'local_coursecode') {
                $out[$i['signal']][] = $i['detail'];
            }
        }
        return $out;
    }

    /**
     * A fake request function: url => [code, location] per method ('*' = any method).
     *
     * @param array $map url => [method|'*' => [code, location]]
     * @return callable fetch
     */
    private function fake(array $map): callable {
        return function (string $url, string $method) use ($map) {
            $r = $map[$url][$method] ?? $map[$url]['*'] ?? [0, ''];
            return ['code' => $r[0], 'location' => $r[1] ?? '', 'error' => $r[0] ? '' : 'no response'];
        };
    }

    public function test_static_checks(): void {
        $html = '<p><a href="https://a.example/x?y=1&amp;z=2">a</a> <a href="/local">l</a> <a href="mailto:x@y">m</a>'
            . '<a href="http://b.example/">b</a><a href="https://a.example/x?y=1&z=2">again</a></p>';
        $this->assertSame(['https://a.example/x?y=1&z=2', 'http://b.example/'], content::extract_links($html));
        $html = '<img src="https://x/one.png"><img src="two.png" alt=""><img src="three.png" alt="Three">';
        $this->assertSame(['one.png'], content::images_without_alt($html));
        $this->assertSame(['h2 → h4 (Deep)'], content::heading_skips('<h2>A</h2><h3>B</h3><h2>C</h2><h4>Deep</h4><h5>E</h5>'));
        $this->assertSame([], content::heading_skips('<h3>Start lower is fine</h3><h4>x</h4>'));
        $this->assertTrue(content::is_empty('<!-- step: {title: X} --><p>&nbsp;</p><div> </div>'));
        $this->assertFalse(content::is_empty('<p><img src="x.png" alt="x"></p>'));
        $this->assertFalse(content::is_empty('<p>Text</p>'));
    }

    public function test_resolve_and_check(): void {
        global $DB;
        $this->resetAfterTest();
        $fetch = $this->fake([
            'https://ok.example/' => ['*' => [200]],
            'https://gone.example/' => ['*' => [404]],
            'https://head.example/' => ['HEAD' => [405], 'GET' => [200]],
            'https://moved.example/a' => ['*' => [301, '/b']],
            'https://moved.example/b' => ['*' => [302, 'https://new.example/c']],
            'https://new.example/c' => ['*' => [200]],
            'https://loop.example/' => ['*' => [302, 'https://loop.example/']],
            'https://flaky.example/' => ['*' => [503]],
        ]);
        $moved = links::resolve('https://moved.example/a', $fetch);
        $this->assertSame(['code' => 200, 'final' => 'https://new.example/c', 'error' => ''], $moved);
        $this->assertSame(200, links::resolve('https://head.example/', $fetch)['code']);
        $this->assertSame('too many redirects', links::resolve('https://loop.example/', $fetch)['error']);

        $waits = [];
        $urls = ['https://ok.example/', 'https://gone.example/', 'https://head.example/', 'https://moved.example/a',
            'https://flaky.example/'];
        $n = links::check($urls, $fetch, null, function ($s) use (&$waits) {
            $waits[] = $s;
        });
        $this->assertSame(['ok' => 2, 'broken' => 1, 'unreachable' => 1, 'redirect' => 1], $n);
        $this->assertSame([10, 30], $waits, 'two retries for the 5xx link, no pacing between different hosts');
        $r = links::results(['https://gone.example/', 'https://moved.example/a', 'https://never.example/']);
        $keys = array_keys($r);
        sort($keys);  // The query has no order; the database decides it.
        $this->assertSame(['https://gone.example/', 'https://moved.example/a'], $keys);
        $this->assertSame('broken', links::state($r['https://gone.example/']));
        $this->assertSame('redirect', links::state($r['https://moved.example/a']));
        $this->assertSame('unreachable', links::state(links::results(['https://flaky.example/'])['https://flaky.example/']));
        $this->assertSame('https://new.example/c', $r['https://moved.example/a']->finalurl);

        // A second check updates the cached row (one row per URL).
        links::check(['https://gone.example/'], $this->fake(['https://gone.example/' => ['*' => [200]]]), null, fn() => null);
        $this->assertSame('ok', links::state(links::results(['https://gone.example/'])['https://gone.example/']));
        $this->assertSame(5, $DB->count_records(links::TABLE));

        $this->assertTrue(links::skipped('https://test.student[X].lab.example/', []));
        $this->assertTrue(links::skipped('https://gw.lab.example:8443/x', ['*.lab.example']));
        $this->assertFalse(links::skipped('https://lab.example.com/', ['*.lab.example']));
        $this->assertSame('https://h.example/a/c', links::absolute('https://h.example/a/b', 'c'));
        $this->assertSame('https://o.example/x', links::absolute('https://h.example/a/b', '//o.example/x'));
    }

    /**
     * A URL that core's curl security blocks (or a body over the cap) is recorded once, with no retries that
     * would hold the cron worker for 40 s.
     */
    public function test_blocked_url_not_retried(): void {
        $this->resetAfterTest();
        $calls = [];
        $fetch = function (string $url, string $method) use (&$calls) {
            $calls[] = "$method $url";
            return ['code' => 0, 'location' => '', 'error' => 'blocked', 'noretry' => true];
        };
        $waits = [];
        $n = links::check(['https://blocked.example/'], $fetch, null, function ($s) use (&$waits) {
            $waits[] = $s;
        });
        $this->assertSame(['ok' => 0, 'broken' => 0, 'unreachable' => 1, 'redirect' => 0], $n);
        $this->assertSame(['HEAD https://blocked.example/'], $calls, 'no GET fallback, no retries');
        $this->assertSame([], $waits);

        // The real request function asks core's curl_security_helper, not a translated error string.
        set_config('curlsecurityblockedhosts', '127.0.0.1');
        $r = links::fetch('http://127.0.0.1/', 'HEAD');
        $this->assertSame([0, true], [$r['code'], $r['noretry']]);
        $this->assertNotSame('', $r['error']);
    }

    /**
     * A redirect whose body was cut is still followed; the size cap aborts past MAXBYTES only.
     */
    public function test_cut_redirect_is_followed_and_size_cap(): void {
        $fetch = function (string $url, string $method) {
            return $url === 'https://big.example/'
                ? ['code' => 302, 'location' => 'https://gone.example/x', 'error' => 'too big', 'noretry' => true]
                : ['code' => 404, 'location' => '', 'error' => ''];
        };
        $r = links::resolve('https://big.example/', $fetch);
        $this->assertSame([404, 'https://gone.example/x'], [$r['code'], $r['final']]);

        $toobig = false;
        $cap = links::size_cap($toobig);
        $this->assertSame(0, $cap(null, 0, links::MAXBYTES, 0, 0));
        $this->assertFalse($toobig);
        $this->assertSame(1, $cap(null, 0, links::MAXBYTES + 1, 0, 0));
        $this->assertTrue($toobig);
        $this->assertSame(1, $cap(null, 0, 10, 0, 0), 'stays aborted');
    }

    public function test_course_signals(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('healthstalemonths', 6, 'local_coursecode');
        set_config('healthlinkskip', '*.lab.example', 'local_coursecode');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Health fixture']);
        $empty = $gen->create_module('page', ['course' => $course->id, 'name' => 'Empty step', 'content' => '<p> </p>']);
        $bad = $gen->create_module('page', ['course' => $course->id, 'name' => 'Messy', 'content' => '<h2>A</h2><h4>B</h4>'
            . '<img src="pic.png"><a href="https://gone.example/">gone</a> <a href="https://moved.example/">moved</a>'
            . '<a href="https://fine.example/">fine</a><a href="https://gw.lab.example/">lab</a>'
            . '<a href="https://unchecked.example/">new</a><a href="https://down.example/">down</a>']);
        $old = $gen->create_module('page', ['course' => $course->id, 'name' => 'Old', 'content' => '<p>Still true.</p>']);
        $DB->set_field('page', 'timemodified', strtotime('-7 months'), ['id' => $old->id]);
        $fetch = $this->fake([
            'https://gone.example/' => ['*' => [404]],
            'https://moved.example/' => ['*' => [301, 'https://moved.example/new']],
            'https://moved.example/new' => ['*' => [200]],
            'https://fine.example/' => ['*' => [200]],
            'https://down.example/' => ['*' => [502]],
        ]);
        $urls = ['https://gone.example/', 'https://moved.example/', 'https://fine.example/', 'https://down.example/'];
        links::check($urls, $fetch, null, fn() => null);

        $want = ['https://gone.example/', 'https://moved.example/', 'https://fine.example/', 'https://unchecked.example/',
            'https://down.example/'];
        $this->assertSame($want, links::collect([$course->id]), 'lab hosts are never requested; unchecked links are collected');
        $got = $this->own($course);
        ksort($got);
        $want = ['altmissing', 'emptypage', 'headingskip', 'linkbroken', 'linkredirect', 'linkunreachable', 'stale'];
        $this->assertSame($want, array_keys($got));
        $this->assertStringContainsString('https://down.example/ did not answer', $got['linkunreachable'][0]);
        $this->assertCount(1, $got['emptypage']);
        $this->assertStringContainsString('pic.png', $got['altmissing'][0]);
        $this->assertSame(['h2 → h4 (B)'], $got['headingskip']);
        $this->assertStringContainsString('https://gone.example/ does not open (404)', $got['linkbroken'][0]);
        $this->assertStringContainsString('https://moved.example/new', $got['linkredirect'][0]);
        $this->assertCount(1, $got['stale'], 'only the page older than 6 months');

        set_config('healthstalemonths', 0, 'local_coursecode');
        $this->assertArrayNotHasKey('stale', $this->own($course), '0 = off');

        // Fix links point to the activity's edit form, view links to the page.
        $issue = array_values(array_filter(registry::course($course)['issues'], fn($i) => $i['signal'] === 'linkbroken'))[0];
        $edit = new \moodle_url('/course/modedit.php', ['update' => $bad->cmid]);
        $this->assertSame($edit->out(false), $issue['fixurl']->out(false));
        $this->assertSame('high', $issue['severity']);
        $this->assertNotEmpty($empty->cmid);
    }

    public function test_report_csv_and_access(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $clean = $gen->create_course(['fullname' => 'A clean course', 'shortname' => 'CLEAN']);
        $broken = $gen->create_course(['fullname' => 'B broken course', 'shortname' => 'BROKEN']);
        $gen->create_module('page', ['course' => $clean->id, 'content' => '<p>Fine.</p>']);
        $gen->create_module('page', ['course' => $broken->id, 'name' => 'Nothing', 'content' => '']);
        $gen->create_module('page', ['course' => $broken->id, 'name' => 'Pic', 'content' => '<img src="p.png">']);

        $rows = registry::report([$clean, $broken]);
        $this->assertSame(['BROKEN', 'CLEAN'], array_map(fn($r) => $r['course']->shortname, $rows), 'worst first');
        $this->assertSame(['high' => 0, 'medium' => 2, 'low' => 0], array_map('intval', $rows[0]['counts']));

        $csv = page::csv($rows, null);
        $this->assertSame('Course', $csv[0][0]);
        $this->assertCount(3 + 1, $csv, 'header, one line per issue, one line for the clean course');
        $this->assertSame(['B broken course', 'BROKEN'], array_slice($csv[1], 0, 2));
        $cat = $DB->get_field('course_categories', 'name', ['id' => $clean->category]);
        $this->assertSame(['A clean course', 'CLEAN', $cat, 0, 0, 0, '', '', '', '', ''], $csv[3]);
        $overview = page::overview($rows, null);
        $this->assertSame(2, $overview['ncourses']);
        $this->assertSame(1, $overview['withissues']);

        // Authors (editing teacher) see their course; non-editing teachers and students see none.
        $author = $gen->create_user();
        $trainer = $gen->create_user();
        $student = $gen->create_user();
        $gen->enrol_user($author->id, $broken->id, 'editingteacher');
        $gen->enrol_user($trainer->id, $broken->id, 'teacher');
        $gen->enrol_user($student->id, $broken->id, 'student');
        $this->assertSame([(int) $broken->id], array_keys(registry::courses((int) $author->id)));
        $this->assertSame([], registry::courses((int) $trainer->id));
        $this->assertSame([], registry::courses((int) $student->id));
        $this->setUser($author);
        $this->assertFalse(page::sees_site());
        $this->setAdminUser();
        $this->assertTrue(page::sees_site());
    }

    public function test_refresh_is_queued_once(): void {
        $this->resetAfterTest();
        $this->assertFalse(links::refresh_pending());
        links::queue_refresh();
        links::queue_refresh();
        $this->assertTrue(links::refresh_pending());
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\local_coursecode\task\check_links::class));
        $this->assertSame(0, links::last_checked());
    }
}
