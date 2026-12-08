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

namespace local_coursecode\health;

/**
 * External link check of the content health page. Results are cached per URL (table local_coursecode_link); the page
 * only reads the cache, a refresh runs as an adhoc task (task\check_links). A link is requested with HEAD, with GET
 * when HEAD is refused; redirects are followed by hand (up to 5) so a moved link shows where it ends up. 4xx = broken,
 * no response or 5xx after the retries = unreachable (down or throttling: not judged broken), a redirect to another URL
 * = redirecting. Hosts of link_skip_hosts() (providers and the setting healthlinkskip) are listed, never requested.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class links {
    /** @var string Cache table. */
    const TABLE = 'local_coursecode_link';
    /** @var int Redirects followed at most. */
    const MAXHOPS = 5;
    /** @var int[] Waits (seconds) before the retries of a URL without response or with a 5xx status. */
    const RETRIES = [10, 30];
    /** @var int Largest response body read (bytes): the check needs the status, not the page. */
    const MAXBYTES = 1048576;
    /** @var string Config key of the time the last refresh was queued. */
    const QUEUED = 'healthlinksqueued';

    /**
     * Host glob patterns never requested: the setting healthlinkskip (one per line or comma) plus every provider's.
     *
     * @return string[] patterns
     */
    public static function skip_patterns(): array {
        $out = preg_split('~[\s,]+~', (string) get_config('local_coursecode', 'healthlinkskip'), -1, PREG_SPLIT_NO_EMPTY);
        foreach (registry::providers() as $p) {
            $out = array_merge($out, $p->link_skip_hosts());
        }
        return array_values(array_unique($out));
    }

    /**
     * Host of a URL; a placeholder host like test.student[X].example (no valid URL) is taken raw.
     *
     * @param string $url url
     * @return string host
     */
    public static function host(string $url): string {
        $host = parse_url($url, PHP_URL_HOST);
        return \core_text::strtolower(is_string($host) && $host !== '' ? $host
            : explode('/', preg_replace('~^https?://~i', '', $url))[0]);
    }

    /**
     * True when a URL is not requested (skipped host, or a placeholder host with brackets).
     *
     * @param string $url url
     * @param string[] $patterns host globs
     * @return bool skipped
     */
    public static function skipped(string $url, array $patterns): bool {
        $host = explode(':', self::host($url))[0];
        if (strpbrk($host, '[]') !== false) {
            return true;
        }
        foreach ($patterns as $p) {
            if (preg_match('~^' . str_replace('\*', '.*', preg_quote(\core_text::strtolower($p), '~')) . '$~', $host)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Cached results of URLs: url => record (url, code, finalurl, error, timechecked); unchecked URLs are missing.
     *
     * @param string[] $urls urls
     * @return array url => \stdClass
     */
    public static function results(array $urls): array {
        global $DB;
        if (!$urls) {
            return [];
        }
        $out = [];
        foreach (array_chunk(array_values(array_unique($urls)), 500) as $chunk) {
            [$in, $params] = $DB->get_in_or_equal(array_map('sha1', $chunk));
            foreach ($DB->get_records_select(self::TABLE, "urlhash $in", $params) as $r) {
                $out[$r->url] = $r;
            }
        }
        return $out;
    }

    /**
     * State of one checked link: 'ok', 'broken' (4xx), 'unreachable' (no response or 5xx after the retries: the site
     * may be down or throttling, so not judged broken) or 'redirect'.
     *
     * @param \stdClass $r cached result
     * @return string state
     */
    public static function state(\stdClass $r): string {
        if ((int) $r->code === 0 || (int) $r->code >= 500) {
            return 'unreachable';
        }
        if ((int) $r->code >= 400) {
            return 'broken';
        }
        return (string) $r->finalurl !== '' && $r->finalurl !== $r->url ? 'redirect' : 'ok';
    }

    /**
     * Every external link of the given courses (all courses when empty), skipped hosts left out.
     *
     * @param int[] $courseids course ids
     * @return string[] urls
     */
    public static function collect(array $courseids = []): array {
        global $DB;
        $ids = $courseids ?: $DB->get_fieldset_select('course', 'id', 'id <> ?', [SITEID]);
        $skip = self::skip_patterns();
        $out = [];
        foreach ($ids as $id) {
            $course = get_course((int) $id);
            foreach (array_keys((new content($course))->links()) as $url) {
                if (!self::skipped($url, $skip)) {
                    $out[$url] = true;
                }
            }
        }
        return array_keys($out);
    }

    /**
     * Request each URL and store the result. $fetch(url, method) returns ['code' => int (0 = no response),
     * 'location' => ?string, 'error' => string]; default: Moodle's curl. One URL at a time, paced (a second between
     * two requests to the same host: sites throttle with 503), two retries (10 s, 30 s) on no response or 5xx.
     *
     * @param string[] $urls urls
     * @param callable|null $fetch request function (tests)
     * @param callable|null $say log callback (one line per URL)
     * @param callable|null $sleep wait function taking seconds (tests); default sleep()
     * @return array counts ok, broken, unreachable, redirect
     */
    public static function check(array $urls, ?callable $fetch = null, ?callable $say = null, ?callable $sleep = null): array {
        global $DB;
        $fetch ??= [self::class, 'fetch'];
        $sleep ??= 'sleep';
        $counts = ['ok' => 0, 'broken' => 0, 'unreachable' => 0, 'redirect' => 0];
        $lasthost = '';
        $skip = self::skip_patterns();
        foreach ($urls as $url) {
            if (self::host($url) === $lasthost) {
                $sleep(1);
            }
            $lasthost = self::host($url);
            $r = self::resolve($url, $fetch, $skip);
            foreach (self::RETRIES as $wait) {
                if (!empty($r['noretry']) || ($r['code'] > 0 && $r['code'] < 500)) {
                    break;  // A blocked or oversized URL stays so: no retries tying up the cron worker.
                }
                $sleep($wait);
                $r = self::resolve($url, $fetch, $skip);
            }
            $rec = (object) ['url' => $url, 'urlhash' => sha1($url), 'code' => $r['code'],
                'finalurl' => $r['final'] !== $url ? $r['final'] : '', 'error' => \core_text::substr($r['error'], 0, 255),
                'timechecked' => time()];
            if ($id = $DB->get_field(self::TABLE, 'id', ['urlhash' => $rec->urlhash])) {
                $rec->id = $id;
                $DB->update_record(self::TABLE, $rec);
            } else {
                $DB->insert_record(self::TABLE, $rec);
            }
            $state = self::state($rec);
            $counts[$state]++;
            if ($say) {
                $say("$state {$r['code']} $url" . ($rec->finalurl !== '' ? " -> {$rec->finalurl}" : ''));
            }
        }
        return $counts;
    }

    /**
     * Follow one URL: HEAD (GET when HEAD gets no response or is refused with 400, 403, 405 or 501), redirects by hand.
     *
     * @param string $url url
     * @param callable $fetch request function
     * @param string[] $skip skip patterns: a redirect into a skipped host ends the chain there, unrequested
     * @return array code, final (last URL requested), error
     */
    public static function resolve(string $url, callable $fetch, array $skip = []): array {
        $current = $url;
        for ($hop = 0; $hop <= self::MAXHOPS; $hop++) {
            $r = $fetch($current, 'HEAD');
            if (empty($r['noretry']) && in_array((int) $r['code'], [0, 400, 403, 405, 501], true)) {
                $r = $fetch($current, 'GET');
            }
            $code = (int) $r['code'];
            if ($code >= 300 && $code < 400 && !empty($r['location'])) {
                $next = self::absolute($current, (string) $r['location']);  // Followed even when its body was cut.
                if ($next === '') {
                    return ['code' => 0, 'final' => $current, 'error' => 'invalid redirect'];
                }
                $current = $next;
                if (self::skipped($current, $skip)) {
                    return ['code' => $code, 'final' => $current, 'error' => ''];
                }
                continue;
            }
            if (!empty($r['noretry'])) {
                return ['code' => $code, 'final' => $current, 'error' => (string) ($r['error'] ?? ''), 'noretry' => true];
            }
            return ['code' => $code, 'final' => $current, 'error' => (string) ($r['error'] ?? '')];
        }
        return ['code' => 0, 'final' => $current, 'error' => 'too many redirects'];
    }

    /**
     * Absolute URL of a Location header relative to the URL that sent it.
     *
     * @param string $base url that redirected
     * @param string $location Location header value
     * @return string absolute url, empty when it cannot be resolved
     */
    public static function absolute(string $base, string $location): string {
        if (preg_match('~^https?://~i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        if (empty($p['scheme']) || empty($p['host'])) {
            return '';
        }
        $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if (str_starts_with($location, '//')) {
            return $p['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $dir = preg_replace('~/[^/]*$~', '/', $p['path'] ?? '/');
        return $origin . $dir . $location;
    }

    /**
     * One request with Moodle's curl (HTTP/1.1, no redirects followed, 20 s timeout, a browser-like user agent, at most
     * MAXBYTES of body). 'noretry' when the URL is blocked (core curl_security_helper) or the body is too large.
     *
     * @param string $url url
     * @param string $method HEAD or GET
     * @return array code, location, error, noretry
     */
    public static function fetch(string $url, string $method): array {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $curl = new \curl(['ignoresecurity' => false]);
        $security = $curl->get_security();
        if ($security->url_is_blocked($url)) {
            return ['code' => 0, 'location' => '', 'error' => $security->get_blocked_url_string(), 'noretry' => true];
        }
        $curl->setHeader(['User-Agent: Mozilla/5.0 (compatible; MoodleContentHealth/1.0)', 'Accept: text/html,*/*']);
        // HTTP/1.1: some sites reset HTTP/2 streams of non-browser clients.
        $opts = ['CURLOPT_FOLLOWLOCATION' => false, 'CURLOPT_TIMEOUT' => 20, 'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_HTTP_VERSION' => CURL_HTTP_VERSION_1_1, 'CURLOPT_MAXFILESIZE' => self::MAXBYTES];
        // MAXFILESIZE trusts Content-Length; a chunked body is cut by counting what arrives.
        $toobig = false;
        $opts['CURLOPT_NOPROGRESS'] = false;
        $opts['CURLOPT_PROGRESSFUNCTION'] = self::size_cap($toobig);
        if ($method === 'HEAD') {
            $curl->head($url, $opts);
        } else {
            $opts['CURLOPT_RANGE'] = '0-4095';
            $curl->get($url, [], $opts);
        }
        $info = $curl->get_info();
        $location = '';
        foreach ((array) $curl->getResponse() as $k => $v) {
            if (strcasecmp((string) $k, 'Location') === 0) {
                $location = is_array($v) ? (string) end($v) : (string) $v;
            }
        }
        $toobig = $toobig || $curl->get_errno() === CURLE_FILESIZE_EXCEEDED;
        // \curl refuses a URL blocked only at request time (DNS changed since the check above) with an error, no errno.
        $blocked = !$curl->get_errno() && (string) $curl->error !== '' && empty($info['http_code']);
        $error = $toobig ? 'response larger than ' . self::MAXBYTES . ' bytes'
            : ($curl->get_errno() || $blocked ? (string) $curl->error : '');
        $code = (int) ($info['http_code'] ?? 0);
        if ($method !== 'HEAD' && $code === 416) {
            $code = 200;  // Range not satisfiable (e.g. an empty body): the resource answered.
        }
        return ['code' => $code, 'location' => $location, 'error' => $error,
            'noretry' => $toobig || $blocked];
    }

    /**
     * curl progress callback that aborts the transfer once more than MAXBYTES arrived ($toobig set): MAXFILESIZE alone
     * trusts Content-Length, a chunked body is cut by counting.
     *
     * @param bool $toobig set to true when the cap was hit
     * @return callable progress function
     */
    public static function size_cap(bool &$toobig): callable {
        return function ($ch, $dltotal, $dlnow) use (&$toobig): int {
            return ($toobig = $toobig || $dlnow > self::MAXBYTES) ? 1 : 0;
        };
    }

    /**
     * Queue a refresh of every link (one task at a time; a queued one is reused).
     */
    public static function queue_refresh(): void {
        $task = new \local_coursecode\task\check_links();
        \core\task\manager::queue_adhoc_task($task, true);
        set_config(self::QUEUED, time(), 'local_coursecode');
    }

    /**
     * True while a refresh is queued or running.
     *
     * @return bool pending
     */
    public static function refresh_pending(): bool {
        return (bool) \core\task\manager::get_adhoc_tasks(\local_coursecode\task\check_links::class);
    }

    /**
     * Time of the most recent check (0 = never).
     *
     * @return int timestamp
     */
    public static function last_checked(): int {
        global $DB;
        return (int) $DB->get_field_sql('SELECT MAX(timechecked) FROM {' . self::TABLE . '}');
    }
}
