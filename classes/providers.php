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
 * The installed coursecode providers (<component>\coursecode\provider) and what the engine asks of all of them.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class providers {
    /** @var provider[]|null component => provider */
    private static ?array $all = null;

    /**
     * Every provider, by component name.
     *
     * @return provider[] component => provider
     */
    public static function all(): array {
        if (self::$all === null) {
            self::$all = [];
            $names = \core_component::get_component_names();
            sort($names);
            foreach ($names as $component) {
                $class = "\\$component\\coursecode\\provider";
                if (class_exists($class) && is_subclass_of($class, provider::class)) {
                    self::$all[$component] = new $class();
                }
            }
        }
        return self::$all;
    }

    /**
     * Extra HTML fields of all providers, in provider order.
     *
     * @return string[] field names
     */
    public static function fields(): array {
        return array_keys(self::field_owners());
    }

    /**
     * Field name => the provider that stores it.
     *
     * @return provider[] field => provider
     */
    public static function field_owners(): array {
        $out = [];
        foreach (self::all() as $p) {
            foreach ($p->fields() as $f) {
                $out[$f] ??= $p;
            }
        }
        return $out;
    }

    /**
     * Built activity types of all providers.
     *
     * @return string[] module names
     */
    public static function built_types(): array {
        return array_keys(self::builders());
    }

    /**
     * The provider that builds a type.
     *
     * @param string $type module name
     * @return provider builder
     */
    public static function builder(string $type): provider {
        return self::builders()[$type] ?? throw new \moodle_exception(
            'error',
            'error',
            '',
            null,
            "no coursecode provider builds $type"
        );
    }

    /**
     * Type => builder.
     *
     * @return provider[] type => provider
     */
    private static function builders(): array {
        $out = [];
        foreach (self::all() as $p) {
            foreach ($p->built_types() as $t) {
                $out[$t] ??= $p;
            }
        }
        return $out;
    }

    /**
     * The section reference key of the providers (the first one), null when none.
     *
     * @return string|null key
     */
    public static function ref_key(): ?string {
        foreach (self::all() as $p) {
            if (($k = $p->ref_key()) !== null) {
                return $k;
            }
        }
        return null;
    }

    /**
     * A referenced section and its unit's meta, null when no provider knows it.
     *
     * @param string $name reference name
     * @return array|null ['section', 'meta']
     */
    public static function ref(string $name): ?array {
        foreach (self::all() as $p) {
            if (($r = $p->ref($name)) !== null) {
                return $r;
            }
        }
        return null;
    }

    /**
     * Code-only course fields of all providers.
     *
     * @param array $def unit YAML
     * @param string $where name for errors
     * @return array key => value
     */
    public static function course_meta(array $def, string $where): array {
        $out = [];
        foreach (self::all() as $p) {
            $out += $p->course_meta($def, $where);
        }
        return $out;
    }

    /**
     * Code-only section fields of all providers.
     *
     * @param array $section section YAML
     * @param string $where name for errors
     * @return array key => value
     */
    public static function section_meta(array $section, string $where): array {
        $out = [];
        foreach (self::all() as $p) {
            $out += $p->section_meta($section, $where);
        }
        return $out;
    }

    /**
     * Code-only activity keys of all providers.
     *
     * @return string[] keys
     */
    public static function activity_meta(): array {
        $out = [];
        foreach (self::all() as $p) {
            $out = array_merge($out, $p->activity_meta());
        }
        return array_values(array_unique($out));
    }

    /**
     * Tell every provider a course's meta and layout.
     *
     * @param int $courseid course id
     * @param array $meta meta
     * @param array $layout sectionid => key
     */
    public static function meta_saved(int $courseid, array $meta, array $layout): void {
        foreach (self::all() as $p) {
            $p->meta_saved($courseid, $meta, $layout);
        }
    }

    /**
     * A step header after every provider's checks and defaults.
     *
     * @param array $head header fields
     * @param string $where name for errors
     * @return array header fields
     */
    public static function step_head(array $head, string $where): array {
        foreach (self::all() as $p) {
            $head = $p->step_head($head, $where);
        }
        return $head;
    }

    /**
     * The header fields to write after a step's title (the providers' order; without providers the step as it is).
     *
     * @param array $step code-only step fields
     * @return array field => value
     */
    public static function step_fields(array $step): array {
        $out = [];
        foreach (self::all() as $p) {
            $out += $p->step_fields($step);
        }
        return $out ?: $step;
    }

    /**
     * Completion rule of a step (the first provider that decides; else on view).
     *
     * @param array $step step fields
     * @return string rule
     */
    public static function step_completion(array $step): string {
        foreach (self::all() as $p) {
            if (($c = $p->step_completion($step)) !== null) {
                return $c;
            }
        }
        return 'view';
    }

    /**
     * Tell every provider that a model was written into a course.
     *
     * @param \stdClass $course course
     * @param array $managed idnumber => [cmid, adef, sectionnum]
     * @param callable $say log callback
     */
    public static function after_apply(\stdClass $course, array $managed, callable $say): void {
        foreach (self::all() as $p) {
            $p->after_apply($course, $managed, $say);
        }
    }
}
