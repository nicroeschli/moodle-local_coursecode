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
 * Pull request of an accepted change request through the GitHub REST API (POST /repos/{owner}/{repo}/pulls); an
 * already open pull request of the same branch is reused. Moodle's curl class, so tests use curl::mock_response().
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class github {
    /**
     * Client of one repository.
     *
     * @param string $api API base URL (https://api.github.com)
     * @param string $repo owner/name
     * @param string $token token with pull request write access
     */
    public function __construct(
        /** @var string API base URL. */
        private string $api,
        /** @var string owner/name. */
        private string $repo,
        /** @var string Token. */
        private string $token
    ) {
        // API: https host (and port, path) only, no user info, query or fragment. Repo: owner/name, no dot-only segment.
        $segments = explode('/', $repo);
        if (
            !preg_match('#^https://[A-Za-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~-]+)*/?\z#', $api)
                || !preg_match('~^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\z~', $repo)
                || array_intersect($segments, ['.', '..'])
        ) {
            throw new \moodle_exception('change_pr', 'local_coursecode', '', 'changeapi must be https and changeghrepo owner/name');
        }
    }

    /**
     * A pull request link as stored and shown: only an https URL (else ''), so a link never runs script.
     *
     * @param string $url URL
     * @return string URL or ''
     */
    public static function safe_url(string $url): string {
        return preg_match('~^https://[^\s"<>]+\z~', $url) && clean_param($url, PARAM_URL) === $url ? $url : '';
    }

    /**
     * One API request.
     *
     * @param string $method GET or POST
     * @param string $path path after the base URL
     * @param array|null $body JSON body
     * @return array [HTTP status, decoded body]
     */
    private function call(string $method, string $path, ?array $body = null): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $c = new \curl();
        $c->setHeader(['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28',
            'Authorization: Bearer ' . $this->token, 'User-Agent: moodle-local_coursecode', 'Content-Type: application/json']);
        $url = rtrim($this->api, '/') . $path;
        $raw = $method === 'POST' ? $c->post($url, json_encode($body)) : $c->get($url);
        $code = (int) ($c->get_info()['http_code'] ?? 0);
        if ($c->get_errno()) {
            throw new \moodle_exception('change_pr', 'local_coursecode', '', $c->error);
        }
        return [$code, json_decode((string) $raw, true) ?: []];
    }

    /**
     * Open a pull request (or find the open one of the branch); its web URL.
     *
     * @param string $branch head branch
     * @param string $base base branch
     * @param string $title title
     * @param string $body Markdown body
     * @return string html_url
     */
    public function pull_request(string $branch, string $base, string $title, string $body): string {
        $pr = ['title' => $title, 'head' => $branch, 'base' => $base, 'body' => $body];
        [$code, $r] = $this->call('POST', "/repos/{$this->repo}/pulls", $pr);
        if ($code >= 200 && $code < 300 && !empty($r['html_url'])) {
            return self::safe_url((string) $r['html_url']);
        }
        // 422 "A pull request already exists for owner:branch": an earlier accept opened it (retry after a failure).
        if (str_contains(json_encode($r), 'already exists')) {
            $owner = explode('/', $this->repo)[0];
            [, $list] = $this->call('GET', "/repos/{$this->repo}/pulls?state=open&head=" . rawurlencode("$owner:$branch"));
            if (!empty($list[0]['html_url'])) {
                return self::safe_url((string) $list[0]['html_url']);
            }
        }
        throw new \moodle_exception('change_pr', 'local_coursecode', '', "HTTP $code " . ($r['message'] ?? ''));
    }
}
