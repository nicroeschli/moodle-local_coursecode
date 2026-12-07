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
 * The installed health check providers (<component>\coursecode\health) and the report they make together: per course
 * the issues of every provider and their count per severity, worst course first.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registry {
    /** @var string Capability to see the content health of a course. */
    const CAP = 'local/coursecode:viewhealth';

    /** @var provider[]|null component => provider */
    private static ?array $providers = null;

    /**
     * Every provider, by component name (sorted).
     *
     * @return provider[] component => provider
     */
    public static function providers(): array {
        if (self::$providers === null) {
            self::$providers = [];
            $names = \core_component::get_component_names();
            sort($names);
            foreach ($names as $component) {
                $class = "\\$component\\coursecode\\health";
                if (class_exists($class) && is_subclass_of($class, provider::class)) {
                    self::$providers[$component] = new $class();
                }
            }
        }
        return self::$providers;
    }

    /**
     * Forget the provider list (tests that add providers).
     */
    public static function reset(): void {
        self::$providers = null;
    }

    /**
     * All signals: key => label, severity, component.
     *
     * @return array key => ['label' => string, 'severity' => string, 'component' => string]
     */
    public static function signals(): array {
        $out = [];
        foreach (self::providers() as $component => $p) {
            foreach ($p->signals() as $key => $s) {
                $out[$key] = $s + ['component' => $component];
            }
        }
        return $out;
    }

    /**
     * Courses whose content health a user may see (the capability in the course), by sort order.
     *
     * @param int $userid user id
     * @return \stdClass[] id => course
     */
    public static function courses(int $userid): array {
        $courses = get_user_capability_course(
            self::CAP,
            $userid,
            true,
            'shortname, fullname, idnumber, category, format, startdate',
            'sortorder'
        ) ?: [];
        $out = [];
        foreach ($courses as $c) {
            if ((int) $c->id !== SITEID) {
                $out[(int) $c->id] = $c;
            }
        }
        return $out;
    }

    /**
     * Issues of one course from every provider, worst first, and the count per severity.
     *
     * @param \stdClass $course course record
     * @return array ['issues' => array[], 'counts' => [severity => int]]
     */
    public static function course(\stdClass $course): array {
        $content = new content($course);
        $issues = [];
        foreach (self::providers() as $component => $p) {
            foreach ($p->course_issues($course, $content) as $issue) {
                $issues[] = $issue + ['component' => $component];
            }
        }
        return ['issues' => self::sorted($issues), 'counts' => self::counts($issues)];
    }

    /**
     * Site issues of every provider (no course), worst first.
     *
     * @return array ['issues' => array[], 'counts' => [severity => int]]
     */
    public static function site(): array {
        $issues = [];
        foreach (self::providers() as $component => $p) {
            foreach ($p->site_issues() as $issue) {
                $issues[] = $issue + ['component' => $component];
            }
        }
        return ['issues' => self::sorted($issues), 'counts' => self::counts($issues)];
    }

    /**
     * Report over courses: one row per course (course, issues, counts), worst first (high, then medium, then low,
     * then name).
     *
     * @param \stdClass[] $courses courses
     * @return array[] rows
     */
    public static function report(array $courses): array {
        $rows = [];
        foreach ($courses as $c) {
            $rows[] = ['course' => $c] + self::course($c);
        }
        usort($rows, fn($a, $b) => self::rank($b['counts']) <=> self::rank($a['counts'])
            ?: strcmp($a['course']->fullname, $b['course']->fullname));
        return $rows;
    }

    /**
     * Sort key of severity counts (more high first, then medium, then low).
     *
     * @param array $counts severity => n
     * @return array key
     */
    public static function rank(array $counts): array {
        return array_map(fn($s) => (int) ($counts[$s] ?? 0), provider::SEVERITIES);
    }

    /**
     * Count per severity.
     *
     * @param array[] $issues issues
     * @return array severity => n
     */
    public static function counts(array $issues): array {
        $out = array_fill_keys(provider::SEVERITIES, 0);
        foreach ($issues as $i) {
            $out[$i['severity']] = ($out[$i['severity']] ?? 0) + 1;
        }
        return $out;
    }

    /**
     * Issues worst first, then by signal, keeping the providers' order within.
     *
     * @param array[] $issues issues
     * @return array[] sorted
     */
    private static function sorted(array $issues): array {
        $order = array_flip(provider::SEVERITIES);
        $keys = array_keys($issues);
        usort($keys, fn($a, $b) => [$order[$issues[$a]['severity']] ?? 9, $issues[$a]['signal'], $a]
            <=> [$order[$issues[$b]['severity']] ?? 9, $issues[$b]['signal'], $b]);
        return array_map(fn($k) => $issues[$k], $keys);
    }
}
