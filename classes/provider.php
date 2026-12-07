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

namespace local_coursecode;

/**
 * Base class of a coursecode provider: another plugin's own per-course data as files.
 *
 * A plugin takes part by shipping classes/coursecode/provider.php (class <component>\coursecode\provider extends this
 * class, like the privacy API's providers); it is only loaded when local_coursecode is installed, so that plugin works
 * without it. Every method has a neutral default: override what the plugin needs.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class provider implements \local_blueprint\builder, \local_blueprint\field_store {
    /**
     * Units this plugin defines under the repo folder (unit arrays as in engine::unit(), plus 'ref' = the name other
     * units reference it by, 'onekey'/'onefile' for a unit of exactly one section).
     *
     * @param string $courses repo folder
     * @param string $filter relative folder prefix ('' = all)
     * @param bool $new include units that exist in Moodle only so far
     * @return array units
     */
    public function units(string $courses, string $filter, bool $new): array {
        return [];
    }

    /**
     * YAML key of a section that references another unit's section (e.g. 'module'), null when none.
     *
     * @return string|null key
     */
    public function ref_key(): ?string {
        return null;
    }

    /**
     * The referenced section: ['section' => Moodle model section, 'meta' => its unit's meta], null when unknown.
     *
     * @param string $name reference name
     * @return array|null section and meta
     */
    public function ref(string $name): ?array {
        return null;
    }

    /**
     * Extra HTML fields of pages and books (chapters and the whole book) this plugin stores, e.g. ['notes']: file
     * <name>.<field>.html next to the content, YAML key <field>.
     *
     * @return string[] field names
     */
    public function fields(): array {
        return [];
    }

    /**
     * A page's field value, null when none.
     *
     * @param string $field field name
     * @param int $pageid page id
     * @return string|null HTML
     */
    public function get_page(string $field, int $pageid): ?string {
        return null;
    }

    /**
     * Store exactly $html ('' = none) as a page's field value.
     *
     * @param string $field field name
     * @param int $pageid page id
     * @param string $html HTML
     * @return bool changed
     */
    public function put_page(string $field, int $pageid, string $html): bool {
        return false;
    }

    /**
     * A book's field values: chapterid (0 = the whole book) => HTML.
     *
     * @param string $field field name
     * @param int $bookid book id
     * @return array chapterid => HTML
     */
    public function get_book(string $field, int $bookid): array {
        return [];
    }

    /**
     * Store exactly $html (chapterid => HTML, '' = none) for a book.
     *
     * @param string $field field name
     * @param int $bookid book id
     * @param array $html chapterid => HTML
     * @return bool changed
     */
    public function put_book(string $field, int $bookid, array $html): bool {
        return false;
    }

    /**
     * Code-only course fields of this plugin from the unit YAML (key => parsed value; only non-empty ones).
     *
     * @param array $def unit YAML
     * @param string $where name for errors
     * @return array key => value
     */
    public function course_meta(array $def, string $where): array {
        return [];
    }

    /**
     * Code-only section fields of this plugin from a section's YAML (key => parsed value; only non-empty ones).
     *
     * @param array $section section YAML
     * @param string $where name for errors
     * @return array key => value
     */
    public function section_meta(array $section, string $where): array {
        return [];
    }

    /**
     * Code-only activity keys of this plugin (taken from the activity YAML as they are).
     *
     * @return string[] keys
     */
    public function activity_meta(): array {
        return [];
    }

    /**
     * A course's code-only meta and layout (sectionid => key) were stored (push, pull, or a copy into another course).
     *
     * @param int $courseid course id
     * @param array $meta meta (course, sections, activities)
     * @param array $layout sectionid => key
     */
    public function meta_saved(int $courseid, array $meta, array $layout): void {
    }

    /**
     * Validate and complete a step header (title is set); throw a moodle_exception naming $where on a bad header.
     *
     * @param array $head header fields
     * @param string $where name for errors
     * @return array header fields
     */
    public function step_head(array $head, string $where): array {
        return $head;
    }

    /**
     * The header fields of a step to write after its title, in order (empty = not this plugin's).
     *
     * @param array $step code-only step fields
     * @return array field => value
     */
    public function step_fields(array $step): array {
        return [];
    }

    /**
     * Completion rule of a step (view, manual, ...), null = not decided here.
     *
     * @param array $step step fields
     * @return string|null rule
     */
    public function step_completion(array $step): ?string {
        return null;
    }

    /**
     * Activity types this plugin builds from files (never read back from Moodle).
     *
     * @return string[] module names
     */
    public function built_types(): array {
        return [];
    }

    /**
     * Fingerprint of a built activity's YAML entry and files.
     *
     * @param array $adef YAML entry
     * @param string $dir unit folder
     * @return string fingerprint
     */
    public function fingerprint(array $adef, string $dir): string {
        return '';
    }

    /**
     * Build (or keep, when its fingerprint is unchanged) a built activity in a course section.
     *
     * @param \stdClass $course course
     * @param int $sectionnum section number
     * @param array $adef YAML entry
     * @param string $dir unit folder
     * @param callable $say log callback
     * @return int cmid
     */
    public function build(\stdClass $course, int $sectionnum, array $adef, string $dir, callable $say): int {
        return 0;
    }

    /**
     * Build state of a built activity: ['build' => fingerprint, 'src' => ['adef', 'dir']|null].
     *
     * @param int $cmid course module id
     * @return array state
     */
    public function built_state(int $cmid): array {
        return ['build' => '', 'src' => null];
    }

    /**
     * After a model was written into a course (push, copy, pull of a run): idnumber => [cmid, adef, sectionnum].
     *
     * @param \stdClass $course course
     * @param array $managed managed activities
     * @param callable $say log callback
     */
    public function after_apply(\stdClass $course, array $managed, callable $say): void {
    }
}
