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

use local_coursecode\engine;

/**
 * Where a change request lands in the course files: the course whose files hold the activity (a run's blueprint, or the
 * course itself when it is a unit), the activity's file (a step file or a page's content file) and the text replacement.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source {
    /**
     * The course whose files hold this course's content: the blueprint of a run (local_blueprint), else the course
     * itself when it was synced from files; null when the course has no file side.
     *
     * @param \stdClass $course course
     * @return \stdClass|null source course
     */
    public static function target(\stdClass $course): ?\stdClass {
        static $cache = [];
        if (array_key_exists($course->id, $cache)) {
            return $cache[$course->id];
        }
        $bp = \local_blueprint\upstream::blueprint_of($course);
        if (!$bp && !empty(\local_blueprint\model::state((int) $course->id)['base'])) {
            $bp = $course;
        }
        return $cache[$course->id] = $bp ?: null;
    }

    /**
     * The file of an activity under a course folder: ['rel' => path relative to $courses, 'step' => bool], null when no
     * unit has it. The unit of $unitidnumber is searched first (a step slug can repeat in other versions), then the others
     * (e.g. a shared module).
     *
     * @param string $courses course folder
     * @param string $unitidnumber idnumber of the source course
     * @param string $idnumber activity idnumber
     * @return array|null location
     */
    public static function locate(string $courses, string $unitidnumber, string $idnumber): ?array {
        if ($idnumber === '' || !is_dir($courses)) {
            return null;
        }
        $units = engine::units($courses);
        usort($units, fn($a, $b) => ($b['idnumber'] === $unitidnumber) <=> ($a['idnumber'] === $unitidnumber));
        foreach ($units as $u) {
            $rel = substr($u['dir'], strlen(rtrim($courses, '/')) + 1);
            foreach ($u['def']['sections'] ?? [] as $s) {
                foreach ($s['activities'] ?? [] as $a) {
                    if (($a['idnumber'] ?? '') === $idnumber && ($a['type'] ?? '') === 'page' && isset($a['content'])) {
                        return ['rel' => "$rel/{$a['content']}", 'step' => false];
                    }
                }
                if (isset($s['steps'])) {
                    foreach (engine::steps($u['dir'], (string) $s['steps'], $u['prefix']) as $st) {
                        if ($st['act']['idnumber'] === $idnumber) {
                            return ['rel' => "$rel/{$st['file']}", 'step' => true];
                        }
                    }
                }
            }
        }
        return null;
    }

    /**
     * [header line, body] of a step file ('' header when there is none): the header is never changed.
     *
     * @param string $content step file content
     * @return string[] [head, body]
     */
    public static function split_head(string $content): array {
        if (preg_match('/^<!--\s*step:.*?-->[ \t]*\R?/', $content, $mm)) {
            return [$mm[0], substr($content, strlen($mm[0]))];
        }
        return ['', $content];
    }

    /**
     * Replace $old by $new exactly once in a file's content (a step file's header line is never touched). The text is
     * matched as written, else HTML-escaped (text copied from the page: & < > as entities), and only in text, never inside
     * a tag or comment (an attribute is not page text a request may change). $new is always written HTML-escaped: the
     * targets are HTML (or Markdown, where entities render the same), never markup from a request. Throws
     * 'change_notfound' / 'change_ambiguous' when the text is not there or there more than once.
     *
     * @param string $content file content
     * @param string $old text now
     * @param string $new proposed text
     * @param bool $step a step file (first line = header)
     * @return string new content
     */
    public static function replace(string $content, string $old, string $new, bool $step): string {
        [$head, $content] = $step ? self::split_head($content) : ['', $content];
        $old = str_replace("\r\n", "\n", $old);
        $new = str_replace("\r\n", "\n", $new);
        $esc = fn($s) => htmlspecialchars($s, ENT_NOQUOTES | ENT_HTML5, 'UTF-8', false);
        foreach ([$old, $esc($old)] as $o) {
            $hits = $o === '' ? [] : self::text_offsets($content, $o);
            if (count($hits) > 1) {
                throw new \moodle_exception('change_ambiguous', 'local_coursecode', '', count($hits));
            }
            if ($hits) {
                return $head . substr_replace($content, $esc($new), $hits[0], strlen($o));
            }
        }
        throw new \moodle_exception('change_notfound', 'local_coursecode');
    }

    /**
     * Offsets of $needle in $html that lie wholly outside tags and comments.
     *
     * @param string $html HTML
     * @param string $needle text
     * @return int[] offsets
     */
    private static function text_offsets(string $html, string $needle): array {
        // Attributes may hold ">" in quotes (as in anchor.php).
        $attrs = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
        preg_match_all('~<!--.*?(?:-->|$)|<[a-zA-Z/!?]' . $attrs . '>?~s', $html, $m, PREG_OFFSET_CAPTURE);
        $tags = array_map(fn($t) => [$t[1], $t[1] + strlen($t[0])], $m[0]);
        $out = [];
        for ($i = strpos($html, $needle); $i !== false; $i = strpos($html, $needle, $i + 1)) {
            $end = $i + strlen($needle);
            if (!array_filter($tags, fn($t) => $i < $t[1] && $end > $t[0])) {
                $out[] = $i;
            }
        }
        return $out;
    }
}
