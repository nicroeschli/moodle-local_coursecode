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

/**
 * Test double of the change repository: a fixed https URL stands for a local bare repository, so the real branch,
 * commit and push code runs against it. Production keeps the https-only check.
 *
 * @package    local_coursecode
 * @category   test
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class test_local_repo extends change\repo {
    /** URL that stands for the local remote. */
    const URL = 'https://git.test.example/acme/content.git';

    /**
     * Repository of a local remote.
     *
     * @param string $path local bare repository ('' when only used to run git)
     * @param string $base base branch
     * @param string $work clone folder
     */
    public function __construct(
        /** @var string Local bare repository. */
        private string $path,
        string $base,
        string $work
    ) {
        parent::__construct(self::URL, $base, $work);
    }

    /**
     * Run git with the stand-in URL replaced by the local path.
     *
     * @param array $args arguments after git
     * @param string|null $cwd working folder
     * @return string output
     */
    public function git(array $args, ?string $cwd = null): string {
        return parent::git(array_map(fn($a) => $a === self::URL ? $this->path : $a, $args), $cwd);
    }

    /**
     * The production environment, plus the file transport for the local remote.
     *
     * @param string $home HOME of git
     * @return array environment
     */
    public function env(string $home): array {
        return ['GIT_ALLOW_PROTOCOL' => 'file:https'] + parent::env($home);
    }

    /**
     * Route request::publish() to this double (reset with \core\di::reset_container()).
     *
     * @param string $path local bare repository
     */
    public static function install(string $path): void {
        \core\di::set(change\repo_factory::class, self::factory($path));
    }

    /**
     * Local bare repository of the Behat test site (made by the step "... is a local content repository").
     *
     * @return string path
     */
    public static function behat_remote(): string {
        global $CFG;
        return "$CFG->dataroot/local_coursecode_behat_repo/remote.git";
    }

    /**
     * Factory that makes this double, whatever the configured remote.
     *
     * @param string $path local bare repository
     * @return change\repo_factory
     */
    public static function factory(string $path): change\repo_factory {
        return new class ($path) extends change\repo_factory {
            /**
             * Factory of the double.
             *
             * @param string $path local bare repository
             */
            public function __construct(
                /** @var string Local bare repository. */
                private string $path
            ) {
            }

            /**
             * The double, whatever the configured remote.
             *
             * @param string $remote remote URL (ignored)
             * @param string $base base branch
             * @param string $work clone folder
             * @param string $token token (ignored)
             * @return change\repo
             */
            public function make(string $remote, string $base, string $work, string $token = ''): change\repo {
                return new test_local_repo($this->path, $base, $work);
            }
        };
    }
}
