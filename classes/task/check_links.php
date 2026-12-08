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

namespace local_coursecode\task;

/**
 * Content health: request every external link of the site's course content and cache the result (Refresh links on
 * the content health page). The page never requests a link itself.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_links extends \core\task\adhoc_task {
    /**
     * Task name.
     *
     * @return string name
     */
    public function get_name(): string {
        return get_string('health_task', 'local_coursecode');
    }

    /**
     * Check all links.
     */
    public function execute(): void {
        $urls = \local_coursecode\health\links::collect();
        $n = \local_coursecode\health\links::check($urls, null, fn($line) => mtrace("links: $line"));
        mtrace("links: {$n['ok']} ok, {$n['broken']} broken, {$n['unreachable']} unreachable, {$n['redirect']} redirecting of "
            . count($urls));
    }
}
