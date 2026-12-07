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

/**
 * Upgrade helpers of local_coursecode.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Move per-entity config keys (<prefix>_<id>) into the plugin's state tables, losslessly: every key whose entity
 * exists becomes one row with the value unchanged; the copy is read back and compared value by value, and only when
 * every value matches are the old keys removed (keys of deleted entities, the orphans, are removed with them).
 * A mismatch stops the upgrade with the old keys still in place. Rollback after a finished upgrade: restore the
 * backup taken before it (make backup / docs/backup.md).
 *
 * A family: [config plugin, regex on the key name, scope, fn(array $match): [entity id, name] or null (no entity),
 * fn(string $value): userid]. Tables: local_coursecode_<scope> (columns <idcol>, courseid, name, value, userid,
 * timemodified).
 *
 * @param array $families families
 * @param array $scopes scope => [table, id column, referenced table]
 * @return array per family regex: [keys, migrated, orphans, md5 of the migrated keys, md5 of the copy]
 */
function local_coursecode_state_from_config(array $families, array $scopes): array {
    global $DB;
    $stats = [];
    $remove = [];
    foreach ($families as [$plugin, $regex, $scope, $map, $user]) {
        [$table, $col, $ref] = $scopes[$scope];
        $rows = $DB->get_records('config_plugins', ['plugin' => $plugin], 'name', 'id, name, value');
        $moved = [];
        $orphans = 0;
        foreach ($rows as $r) {
            if (!preg_match($regex, $r->name, $m)) {
                continue;
            }
            $to = $map($m);
            $course = $to ? local_coursecode_state_course($ref, (int) $to[0]) : null;
            if ($course === null) {
                $orphans++;
                $remove[] = [$plugin, $r->name];
                continue;
            }
            [$id, $name] = $to;
            $rec = (object) [$col => (int) $id, 'courseid' => $course, 'name' => $name, 'value' => (string) $r->value,
                'userid' => $user ? (int) $user((string) $r->value) : 0, 'timemodified' => time()];
            if ($old = $DB->get_record($table, [$col => (int) $id, 'name' => $name], 'id')) {
                $rec->id = $old->id;
                $DB->update_record($table, $rec);
            } else {
                $DB->insert_record($table, $rec);
            }
            $moved[$r->name] = [(int) $id, $name, (string) $r->value];
        }
        ksort($moved);
        $before = $after = '';
        foreach ($moved as $key => [$id, $name, $value]) {
            $copy = $DB->get_field($table, 'value', [$col => $id, 'name' => $name], MUST_EXIST);
            $before .= "$key=$value\n";
            $after .= "$key=$copy\n";
            if ((string) $copy !== $value) {
                throw new \moodle_exception('error', 'error', '', null, "local_coursecode: $key not copied unchanged, upgrade stopped");
            }
            $remove[] = [$plugin, $key];
        }
        $stats[$regex] = [count($moved) + $orphans, count($moved), $orphans, md5($before), md5($after)];
    }
    foreach ($remove as [$plugin, $name]) {
        unset_config($name, $plugin);
    }
    return $stats;
}

/**
 * Course of an entity, null when the entity does not exist (an orphaned key).
 *
 * @param string $ref referenced table
 * @param int $id entity id
 * @return int|null
 */
function local_coursecode_state_course(string $ref, int $id): ?int {
    global $DB;
    $c = match ($ref) {
        'course' => $DB->get_field('course', 'id', ['id' => $id]),
        'course_modules' => $DB->get_field('course_modules', 'course', ['id' => $id]),
    };
    return $c === false ? null : (int) $c;
}

/**
 * Print migration stats on the command line (upgrade log).
 *
 * @param string $plugin plugin
 * @param array $stats stats
 */
function local_coursecode_say_stats(string $plugin, array $stats): void {
    if (!CLI_SCRIPT || PHPUNIT_TEST) {
        return;
    }
    foreach ($stats as $regex => [$keys, $moved, $orphans, $before, $after]) {
        mtrace("$plugin $regex: $keys keys, $moved moved (md5 $before -> $after), $orphans orphans removed");
    }
}

/**
 * Move the per-activity build keys (fp_<cmid>, src_<cmid>) of local_coursecode out of config_plugins.
 *
 * @return array stats per family (see local_coursecode_state_from_config)
 */
function local_coursecode_migrate_config(): array {
    $scopes = ['cm' => ['local_coursecode_cm', 'cmid', 'course_modules']];
    $id = fn(string $name) => fn(array $m) => [(int) $m[1], $name];
    $stats = local_coursecode_state_from_config([
        ['local_coursecode', '/^fp_(\d+)$/', 'cm', $id('fp'), null],
        ['local_coursecode', '/^src_(\d+)$/', 'cm', $id('src'), null],
    ], $scopes);
    local_coursecode_say_stats('local_coursecode', $stats);
    return $stats;
}

/**
 * Clear stored pull request links that are not https (change\github::safe_url()); returns how many.
 *
 * @return int rows cleared
 */
function local_coursecode_clear_unsafe_prurls(): int {
    global $DB;
    $n = 0;
    $select = $DB->sql_isnotempty('local_coursecode_change', 'prurl', true, false);
    foreach ($DB->get_records_select('local_coursecode_change', $select, null, 'id', 'id, prurl') as $r) {
        if (\local_coursecode\change\github::safe_url((string) $r->prurl) === '') {
            $DB->set_field('local_coursecode_change', 'prurl', '', ['id' => $r->id]);
            $n++;
        }
    }
    return $n;
}
