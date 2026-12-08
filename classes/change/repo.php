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
 * The content repository of change requests: a clone in moodledata (setting changerepo = https remote URL), one branch
 * per accepted request from the base branch, one commit, pushed. git runs without a shell (argument list), never asks for
 * a password; an https token goes in as an environment header, never as an argument or into the clone's config.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repo {
    /**
     * Content repository of change requests.
     *
     * @param string $remote remote URL or path
     * @param string $base base branch
     * @param string $work clone folder
     * @param string $token token for an https remote ('' = none)
     */
    public function __construct(
        /** @var string Remote URL or path. */
        private string $remote,
        /** @var string Base branch. */
        private string $base,
        /** @var string Clone folder. */
        private string $work,
        /** @var string Token for an https remote. */
        private string $token = ''
    ) {
        // Only an https remote: no local paths, no ext:: or ssh transports, no option-like value (--upload-pack=...).
        if (!self::https_host($remote)) {
            throw new \moodle_exception('change_git', 'local_coursecode', '', 'the remote must be an https URL');
        }
        self::check_ref($base, 'base branch');
    }

    /**
     * Refuse a branch name git would read as an option or reject (leading dash, "..", control characters, spaces and
     * any of ~ ^ : ? * [ \ @{ ).
     *
     * @param string $name branch name
     * @param string $what what it is, for the message
     * @throws \moodle_exception when the name is not a safe ref
     */
    public static function check_ref(string $name, string $what): void {
        $bad = $name === '' || $name[0] === '-' || $name[0] === '/' || str_ends_with($name, '/') || str_ends_with($name, '.')
            || str_ends_with($name, '.lock') || str_contains($name, '..') || str_contains($name, '//')
            || str_contains($name, '@{') || preg_match('/[\x00-\x20\x7f~^:?*\[\\\\]/', $name);
        if ($bad) {
            throw new \moodle_exception('change_git', 'local_coursecode', '', "invalid $what");
        }
    }

    /**
     * Scheme and host of an https URL ('https://host'), '' when it is not one.
     *
     * @param string $url URL
     * @return string https://host or ''
     */
    public static function https_host(string $url): string {
        return preg_match('~^(https://[A-Za-z0-9.-]+(:\d+)?)/[^\s@]*\z~', $url, $m) ? $m[1] : '';
    }

    /**
     * Clone folder of the site (moodledata).
     *
     * @return string folder
     */
    public static function workdir(): string {
        global $CFG;
        return "$CFG->dataroot/local_coursecode/repo";
    }

    /**
     * Run git; throws with git's message on failure (the token is never in it: it is in the environment only).
     *
     * @param array $args arguments after git
     * @param string|null $cwd working folder (null = the clone)
     * @return string output
     */
    public function git(array $args, ?string $cwd = null): string {
        global $CFG;
        $home = "$CFG->dataroot/local_coursecode/home";
        make_writable_directory($home);
        $env = $this->env($home);
        $p = proc_open(array_merge(['git'], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd ?? $this->work, $env);
        if (!is_resource($p)) {
            throw new \moodle_exception('change_git', 'local_coursecode', '', 'git could not be started');
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (($code = proc_close($p)) !== 0) {
            $msg = trim($err ?: $out);
            $msg = $this->token !== '' ? str_replace($this->token, '***', $msg) : $msg;
            throw new \moodle_exception('change_git', 'local_coursecode', '', 'git ' . $args[0] . " ($code): " . $msg);
        }
        return trim($out);
    }

    /**
     * Environment of a git run: no prompts, no system config, https only, never a redirect (git would send the header
     * to the redirect's host), and the token as a header for the remote's host only, from the environment, never argv.
     *
     * @param string $home HOME of git
     * @return array environment
     */
    public function env(string $home): array {
        $env = ['PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin', 'HOME' => $home, 'GIT_TERMINAL_PROMPT' => '0',
            'GIT_CONFIG_NOSYSTEM' => '1', 'LANG' => 'C', 'GIT_ALLOW_PROTOCOL' => 'https',
            'GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.followRedirects', 'GIT_CONFIG_VALUE_0' => 'false'];
        if ($this->token !== '') {
            $env = ['GIT_CONFIG_COUNT' => '2', 'GIT_CONFIG_KEY_1' => 'http.' . self::https_host($this->remote) . '/.extraHeader',
                'GIT_CONFIG_VALUE_1' => 'Authorization: Basic ' . base64_encode("x-access-token:{$this->token}")] + $env;
        }
        return $env;
    }

    /**
     * Name and mail of a git ident from "Name <mail>": user data, so line breaks, angle brackets and the characters git
     * strips at the ends ('.,:;"\\' and whitespace) are removed; an empty name becomes Moodle.
     *
     * @param string $author "Name <mail>"
     * @return string[] [name, mail]
     */
    public static function ident(string $author): array {
        [$name, $mail] = preg_match('/^(.*) <([^<>]*)>\z/s', $author, $m) ? [$m[1], $m[2]] : [$author, ''];
        $clean = fn($v) => trim(str_replace(['<', '>'], '', preg_replace('/[\x00-\x1f\x7f]+/', ' ', $v)), " \t.,:;\"'\\");
        [$name, $mail] = [$clean($name), $clean($mail)];
        return [$name === '' ? 'Moodle' : $name, $mail];
    }

    /**
     * A clean checkout of a new branch from the remote's base branch (cloned on first use, fetched after).
     *
     * @param string $branch branch name
     */
    public function branch(string $branch): void {
        self::check_ref($branch, 'branch name');
        if (!is_dir("{$this->work}/.git")) {
            if (is_dir($this->work)) {
                remove_dir($this->work);
            }
            make_writable_directory(dirname($this->work));
            $this->git(['clone', '--quiet', '--no-tags', '--branch', $this->base, '--', $this->remote, $this->work], dirname($this->work));
        } else {
            $this->git(['remote', 'set-url', '--', 'origin', $this->remote]);
            $this->git(['fetch', '--quiet', '--no-tags', '--', 'origin', "+refs/heads/{$this->base}:refs/remotes/origin/{$this->base}"]);
        }
        $this->git(['reset', '--hard', '--quiet']);
        $this->git(['clean', '-fdq']);
        $this->git(['checkout', '--quiet', '-B', $branch, "origin/{$this->base}"]);
    }

    /**
     * Commit one file and push the branch (forced: the branch belongs to this request).
     *
     * @param string $rel file relative to the clone
     * @param string $message commit message
     * @param string $author "Name <mail>"
     * @param string $branch branch name
     * @return string commit sha
     */
    public function commit_push(string $rel, string $message, string $author, string $branch): string {
        self::check_ref($branch, 'branch name');
        $this->git(['add', '--', $rel]);
        [$name, $mail] = self::ident($author);
        $this->git(['-c', "user.name=$name", '-c', "user.email=$mail", 'commit', '--quiet', '--author', "$name <$mail>",
            '-m', $message]);
        $sha = $this->git(['rev-parse', 'HEAD']);
        $this->git(['push', '--quiet', '--force', '--', 'origin', "$branch:refs/heads/$branch"]);
        return $sha;
    }
}
