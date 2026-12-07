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

namespace local_coursecode\local;

use core_privacy\local\request\transform;

/**
 * Per-entity state of local_coursecode in its own tables: one row per (entity, name), keyed by the entity id with the
 * course id alongside, so a deleted course or activity takes its rows along (observer) and backup, privacy and reports
 * can find them. Callers use this class only; the storage behind it is not part of the API.
 *
 * Scopes: cm = local_coursecode_cm (cmid -> course_modules).
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class state {
    /** @var array scope => [table, entity id column] */
    const SCOPES = ['cm' => ['local_coursecode_cm', 'cmid']];

    /**
     * Table and id column of a scope.
     *
     * @param string $scope scope
     * @return string[] [table, column]
     */
    private static function scope(string $scope): array {
        if (!isset(self::SCOPES[$scope])) {
            throw new \coding_exception("Unknown state scope $scope");
        }
        return self::SCOPES[$scope];
    }

    /**
     * Value of one name of an entity, null when not set.
     *
     * @param string $scope scope
     * @param int $id entity id
     * @param string $name name
     * @return string|null
     */
    public static function get(string $scope, int $id, string $name): ?string {
        global $DB;
        [$table, $col] = self::scope($scope);
        $v = $DB->get_field($table, 'value', [$col => $id, 'name' => $name]);
        return $v === false ? null : (string) $v;
    }

    /**
     * Set one name of an entity (insert or update; unchanged values are not written).
     *
     * @param string $scope scope
     * @param int $id entity id
     * @param string $name name
     * @param string $value value
     * @param int $userid user the value names (privacy), 0 = nobody
     * @param int|null $courseid course of the entity, looked up when null
     */
    public static function set(string $scope, int $id, string $name, string $value, int $userid = 0, ?int $courseid = null): void {
        global $DB;
        [$table, $col] = self::scope($scope);
        $row = $DB->get_record($table, [$col => $id, 'name' => $name]);
        if ($row) {
            if ((string) $row->value !== $value || (int) $row->userid !== $userid) {
                $DB->update_record($table, (object) ['id' => $row->id, 'value' => $value, 'userid' => $userid,
                    'timemodified' => time()]);
            }
            return;
        }
        $DB->insert_record($table, (object) [$col => $id, 'courseid' => $courseid ?? self::course_of($scope, $id),
            'name' => $name, 'value' => $value, 'userid' => $userid, 'timemodified' => time()]);
    }

    /**
     * Remove one name of an entity.
     *
     * @param string $scope scope
     * @param int $id entity id
     * @param string $name name
     */
    public static function clear(string $scope, int $id, string $name): void {
        global $DB;
        [$table, $col] = self::scope($scope);
        $DB->delete_records($table, [$col => $id, 'name' => $name]);
    }

    /**
     * All values of one name: entity id => value.
     *
     * @param string $scope scope
     * @param string $name name
     * @return string[]
     */
    public static function all(string $scope, string $name): array {
        global $DB;
        [$table, $col] = self::scope($scope);
        return array_map('strval', $DB->get_records_menu($table, ['name' => $name], $col, "$col, value"));
    }

    /**
     * All names of one entity (optionally those starting with a prefix): name => value.
     *
     * @param string $scope scope
     * @param int $id entity id
     * @param string $prefix name prefix, '' = all
     * @return string[]
     */
    public static function names(string $scope, int $id, string $prefix = ''): array {
        global $DB;
        [$table, $col] = self::scope($scope);
        $rows = $DB->get_records_menu($table, [$col => $id], 'name', 'name, value');
        $keep = array_filter($rows, fn($n) => $prefix === '' || str_starts_with($n, $prefix), ARRAY_FILTER_USE_KEY);
        return array_map('strval', $keep);
    }

    /**
     * Rows that name a user, per scope: scope => [row].
     *
     * @param int $userid user
     * @return array
     */
    public static function of_user(int $userid): array {
        global $DB;
        $out = [];
        foreach (self::SCOPES as $scope => [$table]) {
            $out[$scope] = array_values($DB->get_records($table, ['userid' => $userid], 'id'));
        }
        return $out;
    }

    /**
     * Courses with rows that name a user.
     *
     * @param int $userid user
     * @return int[] course ids
     */
    public static function courses_of_user(int $userid): array {
        global $DB;
        $out = [];
        foreach (self::SCOPES as [$table]) {
            $out = array_merge($out, $DB->get_fieldset_select($table, 'DISTINCT courseid', 'userid = ?', [$userid]));
        }
        return array_values(array_unique(array_map('intval', $out)));
    }

    /**
     * Users named by rows of a course.
     *
     * @param int $courseid course id
     * @return int[] user ids
     */
    public static function users_of_course(int $courseid): array {
        global $DB;
        $out = [];
        foreach (self::SCOPES as [$table]) {
            $where = 'courseid = ? AND userid > 0';
            $out = array_merge($out, $DB->get_fieldset_select($table, 'DISTINCT userid', $where, [$courseid]));
        }
        return array_values(array_unique(array_map('intval', $out)));
    }

    /**
     * Rows of a course that name a user (privacy export): [scope, entity id, name, value, timemodified].
     *
     * @param int $userid user
     * @param int $courseid course id
     * @return array
     */
    public static function rows_of_user(int $userid, int $courseid): array {
        global $DB;
        $out = [];
        foreach (self::SCOPES as $scope => [$table, $col]) {
            foreach ($DB->get_records($table, ['userid' => $userid, 'courseid' => $courseid], 'id') as $r) {
                $out[] = ['scope' => $scope, 'id' => (int) $r->{$col}, 'name' => $r->name, 'value' => $r->value,
                    'timemodified' => transform::datetime($r->timemodified)];
            }
        }
        return $out;
    }

    /**
     * Forget a user in the rows of a course (privacy delete): the row stays (it is the entity's state, such as an open
     * exam), the user id is set to 0 in the row and in a JSON value's "by".
     *
     * @param int $userid user
     * @param int|null $courseid course id, null = all courses
     * @param string $scope only this scope ('' = all)
     * @param int $id only this entity of the scope (0 = all)
     */
    public static function anonymise(int $userid, ?int $courseid = null, string $scope = '', int $id = 0): void {
        global $DB;
        foreach (self::SCOPES as $s => [$table, $col]) {
            if ($scope !== '' && $s !== $scope) {
                continue;
            }
            $where = ['userid' => $userid] + ($courseid === null ? [] : ['courseid' => $courseid]) + ($id ? [$col => $id] : []);
            foreach ($DB->get_records($table, $where, 'id') as $r) {
                $v = json_decode((string) $r->value, true);
                if (is_array($v) && array_key_exists('by', $v)) {
                    $v['by'] = 0;
                    $r->value = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
                $DB->update_record($table, (object) ['id' => $r->id, 'userid' => 0, 'value' => $r->value]);
            }
        }
    }

    /**
     * Remove every row of one entity.
     *
     * @param string $scope scope
     * @param int $id entity id
     */
    public static function delete_entity(string $scope, int $id): void {
        global $DB;
        [$table, $col] = self::scope($scope);
        $DB->delete_records($table, [$col => $id]);
    }

    /**
     * Remove every row of a course (all scopes).
     *
     * @param int $courseid course id
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        foreach (self::SCOPES as [$table]) {
            $DB->delete_records($table, ['courseid' => $courseid]);
        }
    }

    /**
     * Remove the rows whose entity no longer exists (all scopes); returns the number removed.
     *
     * @return int
     */
    public static function delete_orphans(): int {
        global $DB;
        $n = 0;
        foreach (self::SCOPES as $scope => [$table, $col]) {
            $ref = self::REFS[$scope];
            $where = "$col NOT IN (SELECT id FROM {{$ref}})";
            $n += $DB->count_records_select($table, $where);
            $DB->delete_records_select($table, $where);
        }
        return $n;
    }

    /** @var array scope => table the entity id refers to */
    const REFS = ['cm' => 'course_modules'];

    /**
     * Course of an entity (0 when it does not exist).
     *
     * @param string $scope scope
     * @param int $id entity id
     * @return int
     */
    private static function course_of(string $scope, int $id): int {
        global $DB;
        return match (self::REFS[$scope]) {
            'course' => $id,
            'course_modules' => (int) $DB->get_field('course_modules', 'course', ['id' => $id]),
        };
    }
}
