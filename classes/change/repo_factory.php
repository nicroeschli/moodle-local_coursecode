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
 * Builds the repository of change requests; resolved through \core\di so tests can swap in a local remote.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class repo_factory {
    /**
     * The repository of a remote (https only, checked by repo).
     *
     * @param string $remote remote URL
     * @param string $base base branch
     * @param string $work clone folder
     * @param string $token token ('' = none)
     * @return repo
     */
    public function make(string $remote, string $base, string $work, string $token = ''): repo {
        return new repo($remote, $base, $work, $token);
    }
}
