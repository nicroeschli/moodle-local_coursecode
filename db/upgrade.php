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
 * Upgrade steps of local_coursecode.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/upgradelib.php');

/**
 * Upgrade the plugin from an older version.
 *
 * @param int $oldversion installed version
 * @return bool
 */
function xmldb_local_coursecode_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();
    if ($oldversion < 2026113000) {
        // Content health: link check cache.
        $t = new xmldb_table('local_coursecode_link');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('urlhash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL);
        $t->add_field('url', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $t->add_field('code', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('finalurl', XMLDB_TYPE_TEXT);
        $t->add_field('error', XMLDB_TYPE_CHAR, '255');
        $t->add_field('timechecked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_index('urlhash', XMLDB_INDEX_UNIQUE, ['urlhash']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }
        upgrade_plugin_savepoint(true, 2026113000, 'local', 'coursecode');
    }
    if ($oldversion < 2026113003) {
        // Change requests.
        $t = new xmldb_table('local_coursecode_change');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $t->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $t->add_field('idnumber', XMLDB_TYPE_CHAR, '100');
        $t->add_field('name', XMLDB_TYPE_CHAR, '255');
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $t->add_field('note', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $t->add_field('oldtext', XMLDB_TYPE_TEXT);
        $t->add_field('newtext', XMLDB_TYPE_TEXT);
        $t->add_field('status', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'open');
        $t->add_field('reviewerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('reviewcomment', XMLDB_TYPE_TEXT);
        $t->add_field('timereviewed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('sourcefile', XMLDB_TYPE_CHAR, '255');
        $t->add_field('branch', XMLDB_TYPE_CHAR, '255');
        $t->add_field('commitsha', XMLDB_TYPE_CHAR, '40');
        $t->add_field('prurl', XMLDB_TYPE_CHAR, '1333');
        $t->add_field('lasterror', XMLDB_TYPE_TEXT);
        $t->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $t->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $t->add_index('status', XMLDB_INDEX_NOTUNIQUE, ['status']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }
        upgrade_plugin_savepoint(true, 2026113003, 'local', 'coursecode');
    }
    if ($oldversion < 2026113005) {
        // Suggestion mode: where on the page a suggestion sits, the content it was made on, needs a manual edit.
        $t = new xmldb_table('local_coursecode_change');
        $fields = [new xmldb_field('anchor', XMLDB_TYPE_TEXT, null, null, null, null, null, 'lasterror'),
            new xmldb_field('contenthash', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'anchor'),
            new xmldb_field('needsedit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'contenthash')];
        foreach ($fields as $f) {
            if (!$dbman->field_exists($t, $f)) {
                $dbman->add_field($t, $f);
            }
        }
        upgrade_plugin_savepoint(true, 2026113005, 'local', 'coursecode');
    }
    if ($oldversion < 2026120100) {
        // symfony/yaml is bundled, the autoload path setting is gone. The token is env-only.
        unset_config('autoload', 'local_coursecode');
        unset_config('changetoken', 'local_coursecode');
        upgrade_plugin_savepoint(true, 2026120100, 'local', 'coursecode');
    }
    if ($oldversion < 2026120130) {
        // Per-activity build state out of config_plugins into an own table.
        $t = new xmldb_table('local_coursecode_cm');
        $t->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $t->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $t->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('name', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL);
        $t->add_field('value', XMLDB_TYPE_TEXT);
        $t->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $t->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $t->add_key('cmid', XMLDB_KEY_FOREIGN, ['cmid'], 'course_modules', ['id']);
        $t->add_key('courseid', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
        $t->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $t->add_index('cmidname', XMLDB_INDEX_UNIQUE, ['cmid', 'name']);
        $t->add_index('name', XMLDB_INDEX_NOTUNIQUE, ['name']);
        if (!$dbman->table_exists($t)) {
            $dbman->create_table($t);
        }
        local_coursecode_migrate_config();
        upgrade_plugin_savepoint(true, 2026120130, 'local', 'coursecode');
    }
    if ($oldversion < 2026120700) {
        // A stored pull request link that is not https is dropped (the page shows only https links anyway).
        local_coursecode_clear_unsafe_prurls();
        upgrade_plugin_savepoint(true, 2026120700, 'local', 'coursecode');
    }
    if ($oldversion < 2026120701) {
        // BUG-05: change requests of courses deleted before the observer removed them.
        $DB->delete_records_select('local_coursecode_change', 'courseid NOT IN (SELECT id FROM {course})');
        upgrade_plugin_savepoint(true, 2026120701, 'local', 'coursecode');
    }
    return true;
}
