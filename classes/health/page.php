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
 * The content health page (health.php): template data of the overview (one row per course, worst first) and of one
 * course's drill-down, and the CSV export (one line per issue).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /**
     * Page URL.
     *
     * @param array $params course, download
     * @return \moodle_url url
     */
    public static function url(array $params = []): \moodle_url {
        return new \moodle_url('/local/coursecode/health.php', $params);
    }

    /**
     * True when the user sees site issues (the capability at site level).
     *
     * @return bool
     */
    public static function sees_site(): bool {
        return has_capability(registry::CAP, \context_system::instance());
    }

    /**
     * String of this plugin.
     *
     * @param string $k key without the health_ prefix
     * @param mixed $a argument
     * @return string text
     */
    private static function str(string $k, $a = null): string {
        return get_string("health_$k", 'local_coursecode', $a);
    }

    /**
     * Severity counts as template data (each with its label and whether it is non-zero).
     *
     * @param array $counts severity => n
     * @return array[] list
     */
    private static function counts(array $counts): array {
        return array_map(fn($s) => ['severity' => $s, 'n' => (int) ($counts[$s] ?? 0), 'nonzero' => !empty($counts[$s]),
            'label' => self::str("sev_$s")], provider::SEVERITIES);
    }

    /**
     * Signals of a row, most frequent first: "Broken link 2 · Empty page 1".
     *
     * @param array[] $issues issues
     * @return array[] signal label + n
     */
    private static function signal_summary(array $issues): array {
        $signals = registry::signals();
        $n = [];
        foreach ($issues as $i) {
            $n[$i['signal']] = ($n[$i['signal']] ?? 0) + 1;
        }
        $out = [];
        foreach ($n as $key => $count) {
            $out[] = ['label' => $signals[$key]['label'] ?? $key, 'n' => $count, 'severity' => $signals[$key]['severity'] ?? ''];
        }
        return $out;
    }

    /**
     * Category names by id.
     *
     * @param \stdClass[] $courses courses
     * @return array id => name
     */
    private static function categories(array $courses): array {
        global $DB;
        $ids = array_unique(array_map(fn($c) => (int) $c->category, $courses));
        return $ids ? $DB->get_records_list('course_categories', 'id', $ids, '', 'id, name') : [];
    }

    /**
     * Template data of the overview.
     *
     * @param array[] $rows registry::report() rows
     * @param array|null $site registry::site() or null when not shown
     * @return array data
     */
    public static function overview(array $rows, ?array $site): array {
        $cats = self::categories(array_column($rows, 'course'));
        $out = [];
        $total = array_fill_keys(provider::SEVERITIES, 0);
        foreach ($rows as $r) {
            $c = $r['course'];
            foreach ($r['counts'] as $s => $n) {
                $total[$s] += $n;
            }
            $out[] = ['id' => (int) $c->id, 'name' => format_string($c->fullname), 'shortname' => format_string($c->shortname),
                'category' => isset($cats[$c->category]) ? format_string($cats[$c->category]->name) : '',
                'url' => self::url(['course' => $c->id])->out(false), 'counts' => self::counts($r['counts']),
                'clean' => !array_sum($r['counts']), 'signals' => self::signal_summary($r['issues'])];
        }
        $data = ['rows' => $out, 'hasrows' => (bool) $out, 'total' => self::counts($total),
            'withissues' => count(array_filter($out, fn($r) => !$r['clean'])), 'ncourses' => count($out),
            'csvurl' => self::url(['download' => 'csv'])->out(false)];
        if ($site && $site['issues']) {
            $data['site'] = ['issues' => self::issues($site['issues']), 'counts' => self::counts($site['counts'])];
        }
        return $data + self::linkstate() + self::legend();
    }

    /**
     * Template data of one course.
     *
     * @param \stdClass $course course
     * @param array $report registry::course()
     * @return array data
     */
    public static function course(\stdClass $course, array $report): array {
        return ['course' => ['id' => (int) $course->id, 'name' => format_string($course->fullname),
            'shortname' => format_string($course->shortname),
            'url' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false)],
            'counts' => self::counts($report['counts']), 'issues' => self::issues($report['issues']),
            'hasissues' => (bool) $report['issues'], 'backurl' => self::url()->out(false),
            'csvurl' => self::url(['course' => $course->id, 'download' => 'csv'])->out(false)] + self::linkstate() + self::legend();
    }

    /**
     * Issues as template data, grouped by severity.
     *
     * @param array[] $issues issues (worst first)
     * @return array[] groups: severity, label, issues
     */
    private static function issues(array $issues): array {
        $signals = registry::signals();
        $groups = [];
        foreach ($issues as $i) {
            $groups[$i['severity']] ??= ['severity' => $i['severity'], 'label' => self::str("sev_{$i['severity']}"),
                'issues' => []];
            $groups[$i['severity']]['issues'][] = ['signal' => $i['signal'],
                'label' => $signals[$i['signal']]['label'] ?? $i['signal'], 'where' => $i['where'], 'detail' => $i['detail'],
                'fixurl' => $i['fixurl'] ? $i['fixurl']->out(false) : '',
                'viewurl' => $i['viewurl'] ? $i['viewurl']->out(false) : ''];
        }
        foreach ($groups as $s => $g) {
            $groups[$s]['n'] = count($g['issues']);
        }
        return array_values($groups);
    }

    /**
     * Link check state: last check, refresh queued.
     *
     * @return array data
     */
    private static function linkstate(): array {
        $last = links::last_checked();
        return ['links' => ['checked' => $last ? userdate($last, get_string('strftimedatetimeshort', 'langconfig')) : '',
            'never' => !$last, 'pending' => links::refresh_pending(), 'sesskey' => sesskey(),
            'action' => self::url()->out(false)]];
    }

    /**
     * Severity legend.
     *
     * @return array data
     */
    private static function legend(): array {
        return ['legend' => array_map(fn($s) => ['severity' => $s, 'label' => self::str("sev_$s"),
            'help' => self::str("sevhelp_$s")], provider::SEVERITIES)];
    }

    /**
     * CSV lines: one per issue; a course without issues gets one line with its counts only.
     *
     * @param array[] $rows registry::report() rows
     * @param array|null $site registry::site() or null
     * @return array[] lines, the first is the header
     */
    public static function csv(array $rows, ?array $site): array {
        $signals = registry::signals();
        $cats = self::categories(array_column($rows, 'course'));
        $out = [[self::str('csv_course'), self::str('csv_shortname'), self::str('csv_category'), self::str('sev_high'),
            self::str('sev_medium'), self::str('sev_low'), self::str('csv_severity'), self::str('csv_signal'),
            self::str('csv_where'), self::str('csv_detail'), self::str('csv_fix')]];
        $line = function (array $head, array $counts, ?array $i) use ($signals) {
            return array_merge($head, array_map(fn($s) => (int) ($counts[$s] ?? 0), provider::SEVERITIES), $i ? [
                self::str("sev_{$i['severity']}"), $signals[$i['signal']]['label'] ?? $i['signal'], $i['where'], $i['detail'],
                $i['fixurl'] ? $i['fixurl']->out(false) : ''] : ['', '', '', '', '']);
        };
        foreach ($rows as $r) {
            $c = $r['course'];
            $head = [format_string($c->fullname), format_string($c->shortname),
                isset($cats[$c->category]) ? format_string($cats[$c->category]->name) : ''];
            foreach ($r['issues'] ?: [null] as $i) {
                $out[] = $line($head, $r['counts'], $i);
            }
        }
        foreach ($site['issues'] ?? [] as $i) {
            $out[] = $line([self::str('site'), '', ''], $site['counts'], $i);
        }
        // A cell a spreadsheet would read as a formula gets a leading quote.
        foreach ($out as $n => $cells) {
            $out[$n] = array_map(fn($c) => is_string($c) && preg_match('/^[=+\-@\t\r]/', $c) ? "'" . $c : $c, $cells);
        }
        return $out;
    }
}
