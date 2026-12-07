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

use local_blueprint\model;
use local_blueprint\upstream;
use Symfony\Component\Yaml\Yaml;

/**
 * Template and module folders of the content repository as units: <courses>/<product>/<version>/course.yaml (product
 * folders with a runs.yaml) and <courses>/_modules/<name>/module.yaml (exactly one section). Their Moodle courses are
 * local_blueprint templates and modules.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class units {
    /**
     * Module and template units of the repo: modules first (templates copy them), then the version folders of the
     * products. $new (pull): also the template versions made in Moodle (New version from this) without a folder yet.
     *
     * @param string $courses repo folder
     * @param string $product product folder ('' = all)
     * @param bool $new include new versions
     * @return array units
     */
    public static function all(string $courses, string $product = '', bool $new = false): array {
        helper::yaml();
        $out = [];
        $root = self::glob_quote($courses);
        foreach (glob("$root/" . upstream::MODULEDIR . '/*/module.yaml') ?: [] as $f) {
            $out[] = self::unit(dirname($f));
        }
        // A product filter is one folder name, taken literally (no path, no glob pattern).
        if ($product === '') {
            $products = glob("$root/*/runs.yaml") ?: [];
        } else if (strpbrk($product, "/\\\0") === false && $product !== '.' && $product !== '..') {
            $products = is_file("$courses/$product/runs.yaml") ? ["$courses/$product/runs.yaml"] : [];
        } else {
            $products = [];
        }
        foreach ($products as $runs) {
            foreach (glob(self::glob_quote(dirname($runs)) . '/*/course.yaml') ?: [] as $f) {
                $out[] = self::unit(dirname($f));
            }
        }
        return $new ? array_merge($out, self::new_units($out)) : $out;
    }

    /**
     * A path as a glob pattern that matches only itself.
     *
     * @param string $path path
     * @return string pattern
     */
    private static function glob_quote(string $path): string {
        // Windows: the backslash is the path separator, and glob() there has no escape character.
        return DIRECTORY_SEPARATOR === '\\' ? $path : preg_replace('/[\\\\*?\[\]]/', '\\\\$0', $path);
    }

    /**
     * A template course whose state names its source ('from', set by New version from this) and that has no folder
     * yet: a unit at <product>/<version>/ that reads its repo side from the source's folder (`src`), so the first pull
     * writes the new folder with the Moodle content.
     *
     * @param array $units units with a folder
     * @return array new units
     */
    private static function new_units(array $units): array {
        global $DB;
        $byidn = [];
        foreach ($units as $u) {
            if ($u['kind'] === 'template') {
                $byidn[$u['idnumber']] = $u;
            }
        }
        $catid = self::category(upstream::TEMPLATES);
        $out = [];
        foreach ($catid ? $DB->get_records('course', ['category' => $catid], 'id', 'id, idnumber') : [] as $c) {
            $src = $byidn[model::state((int) $c->id)['from'] ?? ''] ?? null;
            if (!$src || isset($byidn[$c->idnumber])) {
                continue;
            }
            // The version is what follows the source's own "<base>-template-" (as templates::choices() reads it); the
            // idnumber is Moodle data, so the folder must be new and inside the product folder.
            $prefix = "{$src['def']['idnumber']}-template-";
            $version = str_starts_with($c->idnumber, $prefix) ? substr($c->idnumber, strlen($prefix)) : '';
            $dir = $version !== '' ? upstream::subpath(dirname($src['dir']), $version) : null;
            if ($dir === null || is_link($dir) || file_exists($dir)) {
                continue;
            }
            $out[] = ['src' => $src['dir'], 'dir' => $dir, 'file' => "$dir/course.yaml", 'version' => $version,
                'idnumber' => $c->idnumber, 'shortname' => "{$src['def']['shortname']}-template-$version",
                'fullname' => "{$src['def']['fullname']} $version (template)",
                'name' => "{$src['def']['shortname']} $version"] + $src;
        }
        return $out;
    }

    /**
     * Category of the template or module courses, found by its id number (coursecode-templates, coursecode-modules),
     * so a renamed category is still found and another category of the same name is never taken. A category of that
     * name without an id number (made by an earlier version) is read as the one; with $create it is adopted (gets the
     * id number), else a hidden one is created. Read paths never write.
     *
     * @param string $name upstream::TEMPLATES or upstream::MODULES
     * @param bool $create adopt or create it (write paths)
     * @return int|null category id
     */
    public static function category(string $name, bool $create = false): ?int {
        global $DB;
        $idnumber = 'coursecode-' . strtolower($name);
        $id = $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber]);
        if (!$id) {
            $where = "name = ? AND (idnumber IS NULL OR idnumber = '')";
            $old = $DB->get_records_select('course_categories', $where, [$name], 'id', 'id', 0, 1);
            $id = $old ? (int) reset($old)->id : null;
            if ($id && $create) {
                \core_course_category::get($id, MUST_EXIST, true)->update(['idnumber' => $idnumber]);
            } else if (!$id && $create) {
                $id = \core_course_category::create(['name' => $name, 'idnumber' => $idnumber, 'visible' => 0])->id;
            }
        }
        return $id ? (int) $id : null;
    }

    /**
     * Unit of a module or template folder: kind, Moodle course identity and the YAML.
     *
     * @param string $dir folder
     * @return array unit
     */
    public static function unit(string $dir): array {
        helper::yaml();
        $ismodule = basename(dirname($dir)) === upstream::MODULEDIR;
        $file = $dir . ($ismodule ? '/module.yaml' : '/course.yaml');
        $def = Yaml::parseFile($file);
        if ($ismodule) {
            $name = basename($dir);
            count($def['sections'] ?? []) === 1 || throw new \moodle_exception(
                'error',
                'error',
                '',
                null,
                "$file: a module has exactly one section"
            );
            return ['kind' => 'module', 'dir' => $dir, 'file' => $file, 'def' => $def, 'name' => $name,
                'idnumber' => upstream::module_idnumber($name), 'shortname' => "MODULE-$name",
                'fullname' => $def['fullname'] . ' (module)', 'category' => upstream::MODULES, 'prefix' => "mod-$name", 'ref' => $name,
                'onekey' => "module:$name", 'onefile' => $name];
        }
        $version = basename($dir);
        return ['kind' => 'template', 'dir' => $dir, 'file' => $file, 'def' => $def, 'name' => "{$def['shortname']} $version",
            'version' => $version, 'product' => basename(dirname($dir)),
            'idnumber' => upstream::template_idnumber(
                $def['idnumber'],
                $version
            ), 'shortname' => "{$def['shortname']}-template-$version",
            'fullname' => "{$def['fullname']} $version (template)", 'category' => upstream::TEMPLATES,
            'prefix' => strtolower($def['shortname'])];
    }
}
