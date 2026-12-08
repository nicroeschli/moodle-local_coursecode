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

namespace local_coursecode\coursecode;

use local_coursecode\health\content;
use local_coursecode\health\links;
use local_coursecode\health\provider;

/**
 * Content health signals of the stored HTML: broken, unreachable and redirecting external links (link check cache),
 * empty pages and chapters, images without alt text, skipped heading levels, and content not changed for more than
 * the setting healthstalemonths (Moodle's last change of the page, chapter or section).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class health extends provider {
    /**
     * Signals.
     *
     * @return array key => label, severity
     */
    public function signals(): array {
        $s = fn($k, $sev) => ['label' => get_string("health_sig_$k", 'local_coursecode'), 'severity' => $sev];
        return [
            'linkbroken' => $s('linkbroken', self::HIGH),
            'emptypage' => $s('emptypage', self::MEDIUM),
            'altmissing' => $s('altmissing', self::MEDIUM),
            'linkredirect' => $s('linkredirect', self::LOW),
            'linkunreachable' => $s('linkunreachable', self::LOW),
            'headingskip' => $s('headingskip', self::LOW),
            'stale' => $s('stale', self::LOW),
        ];
    }

    /**
     * Months after which content counts as not changed for long (setting healthstalemonths, 0 = off).
     *
     * @return int months
     */
    public static function stale_months(): int {
        $v = get_config('local_coursecode', 'healthstalemonths');
        return $v === false || $v === '' ? 12 : max(0, (int) $v);
    }

    /**
     * Issues of one course.
     *
     * @param \stdClass $course course
     * @param content $content its content
     * @return array[] issues
     */
    public function course_issues(\stdClass $course, content $content): array {
        $out = [];
        $items = $content->items();
        $str = fn($k, $a = null) => get_string("health_$k", 'local_coursecode', $a);

        // Links: one issue per URL, naming where it is used.
        $links = $content->links();
        $skip = links::skip_patterns();
        $results = links::results(array_keys($links));
        foreach ($links as $url => $where) {
            if (links::skipped($url, $skip) || !isset($results[$url])) {
                continue;
            }
            $r = $results[$url];
            $state = links::state($r);
            if ($state === 'ok') {
                continue;
            }
            $first = $items[$where[0]];
            $names = array_unique(array_map(fn($i) => $items[$i]['name'], $where));
            $label = implode(', ', array_slice($names, 0, 2)) . (count($names) > 2 ? ', …' : '');
            $a = (object) ['url' => $url, 'code' => (int) $r->code ?: ($r->error ?: '?'), 'to' => $r->finalurl,
                'date' => userdate((int) $r->timechecked, get_string('strftimedatetimeshort', 'langconfig'))];
            $out[] = $this->issue("link$state", $label, $str("link$state", $a), $first['fixurl'], $first['viewurl']);
        }

        $months = self::stale_months();
        $cutoff = $months ? strtotime("-$months months") : 0;
        foreach ($items as $item) {
            if (in_array($item['kind'], ['page', 'chapter'], true) && content::is_empty($item['html'])) {
                $out[] = $this->issue('emptypage', $item['name'], $str('emptypage'), $item['fixurl'], $item['viewurl']);
            }
            if ($imgs = content::images_without_alt($item['html'])) {
                $detail = $str('altmissing', implode(', ', $imgs));
                $out[] = $this->issue('altmissing', $item['name'], $detail, $item['fixurl'], $item['viewurl']);
            }
            if ($skips = content::heading_skips($item['html'])) {
                $out[] = $this->issue('headingskip', $item['name'], implode('; ', $skips), $item['fixurl'], $item['viewurl']);
            }
            if ($cutoff && $item['timemodified'] > 0 && $item['timemodified'] < $cutoff) {
                $detail = $str('stale', userdate($item['timemodified'], get_string('strftimedate', 'langconfig')));
                $out[] = $this->issue('stale', $item['name'], $detail, $item['fixurl'], $item['viewurl']);
            }
        }
        return $out;
    }
}
