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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat steps of local_coursecode.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_coursecode extends behat_base {
    /**
     * Push a course folder of tests/fixtures into Moodle (what `cli/content.php --push` does for a repo folder).
     *
     * @Given /^the local_coursecode folder "(?P<name_string>(?:[^"]|\\")*)" is pushed$/
     * @param string $name folder name under tests/fixtures
     */
    public function the_local_coursecode_folder_is_pushed(string $name): void {
        $dir = __DIR__ . '/../fixtures/' . clean_param($name, PARAM_ALPHANUMEXT);
        $result = \local_coursecode\engine::push(\local_coursecode\engine::unit($dir), [], fn() => null);
        if ($result['conflicts']) {
            throw new Exception(implode("\n", $result['conflicts']));
        }
    }

    /**
     * Make a course folder of tests/fixtures the content repository of change requests: the folder committed on
     * main under courses/ in a local repository, a bare clone of it as the remote (no API: never a pull request).
     *
     * @Given /^the local_coursecode folder "(?P<name_string>(?:[^"]|\\")*)" is a local content repository$/
     * @param string $name folder name under tests/fixtures
     */
    public function the_local_coursecode_folder_is_a_local_content_repository(string $name): void {
        global $CFG;
        $name = clean_param($name, PARAM_ALPHANUMEXT);
        $root = make_writable_directory("$CFG->dataroot/local_coursecode_behat_repo");
        remove_dir($root, true);
        $src = "$root/src";
        make_writable_directory("$src/courses");
        $this->copy_dir(__DIR__ . "/../fixtures/$name", "$src/courses/$name");
        $git = $this->local_repo($src);
        $git->git(['init', '--quiet', '--initial-branch=main']);
        $git->git(['add', '.']);
        $git->git(['-c', 'user.name=Behat', '-c', 'user.email=behat@example.com', 'commit', '--quiet', '-m', 'courses']);
        $git->git(['clone', '--quiet', '--bare', $src, \local_coursecode\test_local_repo::behat_remote()], $root);
        // The stand-in https URL: on this Behat site the hook callback di_configuration routes it to the bare clone.
        $settings = ['changerepo' => \local_coursecode\test_local_repo::URL, 'changebase' => 'main', 'changepath' => 'courses',
            'changeapi' => '', 'changeghrepo' => ''];
        foreach ($settings as $k => $v) {
            set_config($k, $v, 'local_coursecode');
        }
    }

    /**
     * The test double of the change repository (git runs on a local path; the production class allows https only).
     *
     * @param string $work folder git runs in
     * @return \local_coursecode\test_local_repo
     */
    private function local_repo(string $work): \local_coursecode\test_local_repo {
        require_once(__DIR__ . '/../fixtures/test_local_repo.php');
        return new \local_coursecode\test_local_repo('', 'main', $work);
    }

    /**
     * Copy a directory tree.
     *
     * @param string $from source
     * @param string $to target (created)
     */
    private function copy_dir(string $from, string $to): void {
        make_writable_directory($to);
        foreach (scandir($from) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            is_dir("$from/$f") ? $this->copy_dir("$from/$f", "$to/$f") : copy("$from/$f", "$to/$f");
        }
    }

    /**
     * Select words of the activity's content as a mouse drag would (suggestion mode reacts to the selection).
     *
     * @When /^I select "(?P<words_string>(?:[^"]|\\")*)" in the activity content$/
     * @param string $words words inside one text node of the content
     */
    public function i_select_in_the_activity_content(string $words): void {
        $this->require_javascript();
        $js = 'return (function(w) {
            var root = document.querySelector("#region-main .box.generalbox .no-overflow");
            var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
            for (var n = walker.nextNode(); n; n = walker.nextNode()) {
                var i = n.data.indexOf(w);
                if (i >= 0 && !n.parentElement.closest("[data-cc-ui]")) {
                    var r = document.createRange();
                    r.setStart(n, i);
                    r.setEnd(n, i + w.length);
                    var sel = window.getSelection();
                    sel.removeAllRanges();
                    sel.addRange(r);
                    return true;
                }
            }
            return false;
        })(' . json_encode($words) . ');';
        if (!$this->evaluate_script($js)) {
            throw new \Behat\Mink\Exception\ExpectationException("\"$words\" is not in the activity content", $this->getSession());
        }
        // In suggest mode the floating "Suggest a change" button follows the selection (next animation frame).
        $this->spin(function ($context) {
            return $context->evaluate_script('return !document.body.classList.contains("cc-suggesting")
                || !!document.querySelector("[data-cc-float]:not([hidden])");');
        });
    }

    /**
     * The branch of the latest accepted change request in the local content repository has the text in its file.
     *
     * @Then /^the change request branch in the local content repository contains "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text expected text
     */
    public function the_change_request_branch_contains(string $text): void {
        global $DB;
        $r = $DB->get_records(\local_coursecode\change\request::TABLE, ['status' => 'accepted'], 'id DESC', '*', 0, 1);
        $r = reset($r);
        if (!$r || $r->branch === '') {
            throw new \Behat\Mink\Exception\ExpectationException('no accepted change request with a branch', $this->getSession());
        }
        $git = $this->local_repo(\local_coursecode\test_local_repo::behat_remote());
        $file = $git->git(['show', "{$r->branch}:courses/{$r->sourcefile}"]);
        if (!str_contains($file, $text)) {
            $msg = "\"$text\" is not in {$r->sourcefile} on {$r->branch}: $file";
            throw new \Behat\Mink\Exception\ExpectationException($msg, $this->getSession());
        }
    }
}
