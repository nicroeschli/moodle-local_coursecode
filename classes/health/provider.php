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
 * A health check provider: one plugin's signals about what is wrong or ageing in a course's content.
 *
 * A plugin ships `classes/coursecode/health.php` (class `<component>\coursecode\health extends
 * \local_coursecode\health\provider`); the content health page asks every installed provider. Signals are computed
 * from data the site already has (no network on page load); thresholds are plugin settings.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class provider {
    /** @var string Must be fixed: the content is wrong for learners. */
    const HIGH = 'high';
    /** @var string Should be checked by an author. */
    const MEDIUM = 'medium';
    /** @var string Ageing or worth a look. */
    const LOW = 'low';
    /** @var string[] Severities, worst first. */
    const SEVERITIES = [self::HIGH, self::MEDIUM, self::LOW];

    /**
     * The signals of this provider: key => [label, severity]. Keys are unique site-wide (prefix them).
     *
     * @return array key => ['label' => string, 'severity' => string]
     */
    abstract public function signals(): array;

    /**
     * The issues of one course.
     *
     * @param \stdClass $course course record
     * @param content $content the course's stored content (shared by all providers)
     * @return array[] issues, see {@see self::issue()}
     */
    abstract public function course_issues(\stdClass $course, content $content): array;

    /**
     * Issues that belong to no course (e.g. site documentation), shown only to users who hold the content health
     * capability at site level.
     *
     * @return array[] issues
     */
    public function site_issues(): array {
        return [];
    }

    /**
     * Hosts (glob patterns, * = any characters) whose links are listed but never requested by the link check,
     * e.g. hosts that exist only inside a lab.
     *
     * @return string[] patterns
     */
    public function link_skip_hosts(): array {
        return [];
    }

    /**
     * One issue.
     *
     * @param string $signal signal key of this provider
     * @param string $where where it is (activity, chapter, step or goal name), plain text
     * @param string $detail what is wrong, plain text
     * @param \moodle_url|null $fixurl where to fix it
     * @param \moodle_url|null $viewurl where to see it
     * @return array issue
     */
    protected function issue(
        string $signal,
        string $where,
        string $detail,
        ?\moodle_url $fixurl = null,
        ?\moodle_url $viewurl = null
    ): array {
        return ['signal' => $signal, 'severity' => $this->signals()[$signal]['severity'] ?? self::LOW,
            'where' => $where, 'detail' => $detail, 'fixurl' => $fixurl, 'viewurl' => $viewurl];
    }
}
