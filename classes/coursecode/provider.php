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

use local_coursecode\builder;
use local_coursecode\units;

/**
 * local_coursecode's own part: the template and module folders of local_blueprint as units (units), sections that
 * reference a module ({module: <name>}), and the built activities: quiz questions, feedback items and H5P packages are
 * built from repo files (builder) and never read back; the model holds their build fingerprint and source, so copies of
 * the course (templates, runs) are rebuilt from the same files; edits in Moodle are not pulled.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider extends \local_coursecode\provider {
    /**
     * Module and template units (the filter is a product folder).
     *
     * @param string $courses repo folder
     * @param string $filter product folder ('' = all)
     * @param bool $new include new versions made in Moodle
     * @return array units
     */
    public function units(string $courses, string $filter, bool $new): array {
        return units::all($courses, $filter, $new);
    }

    /**
     * Sections reference a module by `module: <name>`.
     *
     * @return string|null key
     */
    public function ref_key(): ?string {
        return 'module';
    }

    /**
     * The module course's section and meta.
     *
     * @param string $name module name
     * @return array|null section and meta
     */
    public function ref(string $name): ?array {
        return \local_blueprint\upstream::module_ref($name);
    }

    /**
     * Quiz, feedback and H5P.
     *
     * @return string[] module names
     */
    public function built_types(): array {
        return builder::BUILT;
    }

    /**
     * Fingerprint of the YAML entry and its files.
     *
     * @param array $adef YAML entry
     * @param string $dir unit folder
     * @return string fingerprint
     */
    public function fingerprint(array $adef, string $dir): string {
        return builder::fingerprint($adef, $dir);
    }

    /**
     * Build (or keep) the activity.
     *
     * @param \stdClass $course course
     * @param int $sectionnum section number
     * @param array $adef YAML entry
     * @param string $dir unit folder
     * @param callable $say log callback
     * @return int cmid
     */
    public function build(\stdClass $course, int $sectionnum, array $adef, string $dir, callable $say): int {
        return builder::build($course, $sectionnum, $adef, $dir, $say);
    }

    /**
     * Fingerprint and source of a built activity.
     *
     * @param int $cmid course module id
     * @return array state
     */
    public function built_state(int $cmid): array {
        return builder::state($cmid);
    }
}
