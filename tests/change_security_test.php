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

use local_coursecode\change\source;

/**
 * Security regressions of change requests that need no repository fixture (Wave B).
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(source::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(change\repo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(change\github::class)]
final class change_security_test extends \advanced_testcase {
    /**
     * A raw match of the old text still writes the new text HTML-escaped (no markup from a request).
     */
    public function test_replace_escapes_new_text_on_raw_match(): void {
        $this->assertSame(
            '<p>Save &lt;img src=x onerror=alert(1)&gt; &amp; go</p>',
            source::replace('<p>Click OK</p>', 'Click OK', 'Save <img src=x onerror=alert(1)> & go', false)
        );
        $this->assertSame('<p>A &amp; C</p>', source::replace('<p>A &amp; B</p>', 'A & B', 'A & C', false));
    }

    /**
     * Text inside a tag (attribute values, URLs) is not page text: a request never matches it.
     */
    public function test_replace_never_matches_inside_tags(): void {
        $html = '<p><img src="diagram.png" alt="System overview"> <a href="https://example.com/docs">Docs</a></p>';
        foreach (
            [['System overview', 'System overview" onerror="alert(1)'], ['src="diagram.png"', 'src=x onerror=alert(1)'],
                ['https://example.com/docs', 'javascript:alert(1)']] as [$old, $new]
        ) {
            try {
                source::replace($html, $old, $new, false);
                $this->fail("matched inside a tag: $old");
            } catch (\moodle_exception $e) {
                $this->assertSame('change_notfound', $e->errorcode);
            }
        }
        // The same words in text are found; one copy in an attribute does not make it ambiguous.
        $this->assertSame('<p><img alt="Docs"> Guide</p>', source::replace('<p><img alt="Docs"> Docs</p>', 'Docs', 'Guide', false));
    }

    /**
     * Only an https remote; a path, another transport or an option-like value is refused before git runs.
     */
    public function test_repo_rejects_non_https_remote(): void {
        foreach (
            ['/var/repo.git', 'file:///etc', 'ext::sh -c id', '--upload-pack=id', 'ssh://git@github.com/a/b.git',
                'http://github.com/a/b.git', 'https://'] as $remote
        ) {
            try {
                new change\repo($remote, 'main', make_request_directory());
                $this->fail("accepted $remote");
            } catch (\moodle_exception $e) {
                $this->assertSame('change_git', $e->errorcode, $remote);
            }
        }
        $this->assertSame('https://github.com', change\repo::https_host('https://github.com/acme/content.git'));
        $this->assertSame('', change\repo::https_host("https://github.com/acme/content.git\n"));
        $this->assertSame('', change\repo::https_host('https://github.com/x@evil.example/r.git'));
        new change\repo('https://github.com/acme/content.git', 'main', make_request_directory());
    }

    /**
     * Git never follows a redirect (it would send the header to the new host), the token is a header
     * for the remote's host only and never in argv; a display name cannot forge or break the commit ident.
     */
    public function test_git_env_and_ident(): void {
        $env = (new change\repo('https://github.com/acme/content.git', 'main', make_request_directory(), 'tok'))->env('/h');
        $cfg = [];
        for ($i = 0; $i < (int) $env['GIT_CONFIG_COUNT']; $i++) {
            $cfg[$env["GIT_CONFIG_KEY_$i"]] = $env["GIT_CONFIG_VALUE_$i"];
        }
        $this->assertSame('false', $cfg['http.followRedirects']);
        $this->assertSame('Authorization: Basic ' . base64_encode('x-access-token:tok'), $cfg['http.https://github.com/.extraHeader']);
        $this->assertSame(['http.followRedirects', 'http.https://github.com/.extraHeader'], array_keys($cfg));
        $this->assertSame('https', $env['GIT_ALLOW_PROTOCOL']);
        $noenv = (new change\repo('https://github.com/acme/content.git', 'main', make_request_directory()))->env('/h');
        $this->assertSame('1', $noenv['GIT_CONFIG_COUNT']);

        $this->assertSame(['Alice Bob', 'alice@example.com'], change\repo::ident("Alice\nBob <alice@example.com>"));
        $this->assertSame(['Moodle', 'a@x.ch'], change\repo::ident('<.> <a@x.ch>'));
        $this->assertSame(['Moodle', 'a@x.ch'], change\repo::ident('... <a@x.ch>'));
        $this->assertSame(['Eve Mallory', 'x@y.ch'], change\repo::ident("Eve>\r\nMallory <x@y.ch>"));
    }

    /**
     * The GitHub client takes only owner/name and an https API; a pull request link is kept only when https.
     */
    public function test_github_rejects_bad_repo_and_prurl(): void {
        $cases = [['https://api.github.com', '../x'], ['https://api.github.com', 'a/b/c'], ['http://api.github.com', 'a/b'],
            ['https://api.github.com', 'a/..'], ['https://api.github.com@attacker.example', 'a/b'],
            ['https://api.github.com?x=', 'a/b'], ['https://api.github.com#', 'a/b'], ["https://api.github.com\n", 'a/b'],
            ['https://api.github.com', './.'], ['https://api.github.com', './foo'], ['https://api.github.com', "acme/content\n"]];
        foreach ($cases as [$api, $repo]) {
            try {
                new change\github($api, $repo, 't');
                $this->fail("accepted $api $repo");
            } catch (\moodle_exception $e) {
                $this->assertSame('change_pr', $e->errorcode);
            }
        }
        \curl::mock_response(json_encode(['html_url' => 'javascript:alert(1)']));
        $this->assertSame('', (new change\github('https://api.github.com', 'acme/content', 't'))->pull_request('b', 'main', 'T', ''));
        $this->assertSame('', change\github::safe_url('javascript:alert(1)'));
        $this->assertSame('', change\github::safe_url('https://x" onmouseover="alert(1)'));
        $this->assertSame('', change\github::safe_url("https://github.com/acme/content/pull/1\n"));
        new change\github('https://ghe.example.com/api/v3', '.github/content', 't');  // GitHub Enterprise, dot names
        $this->assertSame('https://github.com/acme/content/pull/1', change\github::safe_url('https://github.com/acme/content/pull/1'));
    }

    /**
     * The one-off upgrade step drops stored pull request links that are not https.
     */
    public function test_clear_unsafe_prurls(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/local/coursecode/db/upgradelib.php');
        $row = fn(string $url) => $DB->insert_record('local_coursecode_change', ['cmid' => 1, 'courseid' => 1, 'userid' => 2,
            'name' => 'x', 'note' => '', 'status' => 'accepted', 'prurl' => $url, 'timecreated' => 1, 'timemodified' => 1]);
        $bad = $row('javascript:alert(1)');
        $good = $row('https://github.com/acme/content/pull/1');
        $none = $row('');

        $this->assertSame(1, local_coursecode_clear_unsafe_prurls());

        $this->assertSame('', $DB->get_field('local_coursecode_change', 'prurl', ['id' => $bad]));
        $this->assertSame('https://github.com/acme/content/pull/1', $DB->get_field('local_coursecode_change', 'prurl', ['id' => $good]));
        $this->assertSame('', $DB->get_field('local_coursecode_change', 'prurl', ['id' => $none]));
    }

    /**
     * Item 10: the change request screenshot takes raster images only (the 'image' group would let SVG through).
     */
    public function test_screenshot_types_are_raster_only(): void {
        $types = change\request::file_options()['accepted_types'];
        $this->assertSame(['.png', '.jpg', '.jpeg', '.gif', '.webp'], $types);
        $this->assertNotContains('.svg', (new \core_form\filetypes_util())->normalize_file_types($types));
    }

    /**
     * Review of item 10: what the draft area saves is checked by content, not by accepted_types (core does not apply
     * them on save): an SVG or a text file named .png is dropped, a real PNG kept.
     */
    public function test_saved_screenshot_must_be_a_raster_image(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $cm = get_fast_modinfo($course)->get_cm($page->cmid);
        $fs = get_file_storage();
        $usercontext = \context_user::instance($USER->id)->id;
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $draft = function (string $name, string $content) use ($fs, $usercontext): int {
            $draftid = file_get_unused_draft_itemid();
            $fs->create_file_from_string(['contextid' => $usercontext, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $draftid, 'filepath' => '/', 'filename' => $name], $content);
            return $draftid;
        };
        $stored = function (int $id) use ($fs, $course): array {
            $files = $fs->get_area_files(
                \context_course::instance($course->id)->id,
                'local_coursecode',
                change\request::AREA,
                $id,
                'id',
                false
            );
            return array_values(array_map(fn($f) => $f->get_filename(), $files));
        };
        $svg = change\request::create($cm, (int) $USER->id, 'x', '', '', $draft('x.svg', '<svg onload="alert(1)"/>'));
        $fake = change\request::create($cm, (int) $USER->id, 'x', '', '', $draft('x.png', '<script>alert(1)</script>'));
        $real = change\request::create($cm, (int) $USER->id, 'x', '', '', $draft('shot.png', $png));
        $this->assertSame([], $stored($svg));
        $this->assertSame([], $stored($fake));
        $this->assertSame(['shot.png'], $stored($real));
    }
}
