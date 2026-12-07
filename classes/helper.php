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
 * The YAML parser of the file side (Moodle ships none). The Moodle helpers (files, completion, dates) are
 * local_blueprint\model's.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /** @var bool the bundled autoloader is registered */
    private static bool $yamlloaded = false;

    /**
     * Load the YAML parser: symfony/yaml bundled in vendor/ (thirdpartylibs.xml). Every YAML read goes through here.
     */
    public static function yaml(): void {
        if (self::$yamlloaded || class_exists(\Symfony\Component\Yaml\Yaml::class)) {
            return;
        }
        self::$yamlloaded = true;
        $vendor = __DIR__ . '/../vendor/symfony';
        require_once($vendor . '/deprecation-contracts/function.php');
        if (!function_exists('ctype_alpha')) {
            require_once($vendor . '/polyfill-ctype/bootstrap.php');
        }
        spl_autoload_register(static function (string $class) use ($vendor): void {
            $prefixes = ['Symfony\\Component\\Yaml\\' => '/yaml/', 'Symfony\\Polyfill\\Ctype\\' => '/polyfill-ctype/'];
            foreach ($prefixes as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    $file = $vendor . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                    if (is_readable($file)) {
                        require_once($file);
                    }
                    return;
                }
            }
        });
    }
}
