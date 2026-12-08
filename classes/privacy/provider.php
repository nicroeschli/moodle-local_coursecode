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

namespace local_coursecode\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_coursecode\change\request;

/**
 * Privacy provider of local_coursecode: change requests (who suggested a change, their note, texts and screenshot; who
 * reviewed it and their comment), per course. The sync state, build state and link check results hold no personal data.
 * Deleting a user removes the requests they suggested (with the screenshot) and blanks them as reviewer; what was
 * already pushed to the content repository (commit author, pull request) is outside Moodle.
 *
 * @package    local_coursecode
 * @copyright  2026 Nicolas Roeschli
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * The stored personal data.
     *
     * @param collection $collection collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(request::TABLE, [
            'userid' => 'privacy:metadata:change:userid',
            'note' => 'privacy:metadata:change:note',
            'oldtext' => 'privacy:metadata:change:oldtext',
            'newtext' => 'privacy:metadata:change:newtext',
            'anchor' => 'privacy:metadata:change:anchor',
            'reviewerid' => 'privacy:metadata:change:reviewerid',
            'reviewcomment' => 'privacy:metadata:change:reviewcomment',
            'timecreated' => 'privacy:metadata:change:timecreated',
            'timereviewed' => 'privacy:metadata:change:timereviewed',
        ], 'privacy:metadata:change');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:changeshot');
        $collection->add_database_table(
            'local_coursecode_cm',
            ['userid' => 'privacy:metadata:state:userid'],
            'privacy:metadata:state'
        );
        $collection->add_external_location_link('git', [
            'fullname' => 'privacy:metadata:git:fullname',
            'note' => 'privacy:metadata:git:note',
        ], 'privacy:metadata:git');
        return $collection;
    }

    /**
     * Course contexts with requests the user suggested or reviewed.
     *
     * @param int $userid user id
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql("SELECT ctx.id FROM {context} ctx
            JOIN {" . request::TABLE . "} c ON c.courseid = ctx.instanceid AND ctx.contextlevel = :level
            WHERE c.userid = :u1 OR c.reviewerid = :u2", ['level' => CONTEXT_COURSE, 'u1' => $userid, 'u2' => $userid]);
        return $list;
    }

    /**
     * Users with requests (suggested or reviewed) in a course context.
     *
     * @param userlist $userlist list
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_COURSE) {
            return;
        }
        foreach (['userid', 'reviewerid'] as $field) {
            $sql = "SELECT $field FROM {" . request::TABLE . "} WHERE courseid = :c AND $field > 0";
            $userlist->add_from_sql($field, $sql, ['c' => $context->instanceid]);
        }
    }

    /**
     * Export the user's requests (suggested or reviewed) per course, with the screenshots of their own.
     *
     * @param approved_contextlist $contextlist contexts
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $uid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel != CONTEXT_COURSE) {
                continue;
            }
            $params = ['c' => $context->instanceid, 'u1' => $uid, 'u2' => $uid];
            $rows = $DB->get_records_select(request::TABLE, 'courseid = :c AND (userid = :u1 OR reviewerid = :u2)', $params, 'id');
            $out = [];
            foreach ($rows as $r) {
                $out[] = ['id' => $r->id, 'activity' => $r->name,
                    'suggestedbyyou' => transform::yesno((int) $r->userid === $uid),
                    'reviewedbyyou' => transform::yesno((int) $r->reviewerid === $uid), 'note' => $r->note,
                    'oldtext' => $r->oldtext, 'newtext' => $r->newtext, 'anchor' => (string) $r->anchor, 'status' => $r->status,
                    'reviewcomment' => $r->reviewcomment, 'pullrequest' => $r->prurl,
                    'timecreated' => transform::datetime($r->timecreated),
                    'timereviewed' => $r->timereviewed ? transform::datetime($r->timereviewed) : '-'];
                if ((int) $r->userid === $uid) {
                    $path = [get_string('change_title', 'local_coursecode'), (string) $r->id];
                    writer::with_context($context)->export_area_files($path, 'local_coursecode', request::AREA, (int) $r->id);
                }
            }
            if ($out) {
                $path = [get_string('change_title', 'local_coursecode')];
                writer::with_context($context)->export_data($path, (object) ['requests' => $out]);
            }
        }
    }

    /**
     * Delete the requests of a course (with screenshots).
     *
     * @param \context $context context
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel == CONTEXT_COURSE) {
            get_file_storage()->delete_area_files($context->id, 'local_coursecode', request::AREA);
            $DB->delete_records(request::TABLE, ['courseid' => $context->instanceid]);
        }
    }

    /**
     * Delete one user's data in the given contexts.
     *
     * @param approved_contextlist $contextlist contexts
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $uid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users($context, [$uid]);
        }
    }

    /**
     * Delete several users' data in one context.
     *
     * @param approved_userlist $userlist users
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Remove the requests the users suggested (and their screenshots) and blank them as reviewer.
     *
     * @param \context $context course context
     * @param int[] $userids users
     */
    private static function delete_users(\context $context, array $userids): void {
        global $DB;
        if ($context->contextlevel != CONTEXT_COURSE || !$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['c'] = $context->instanceid;
        $fs = get_file_storage();
        foreach ($DB->get_fieldset_select(request::TABLE, 'id', "courseid = :c AND userid $in", $params) as $id) {
            $fs->delete_area_files($context->id, 'local_coursecode', request::AREA, (int) $id);
        }
        $DB->delete_records_select(request::TABLE, "courseid = :c AND userid $in", $params);
        $DB->set_field_select(request::TABLE, 'reviewerid', 0, "courseid = :c AND reviewerid $in", $params);
        $where = "courseid = :c AND reviewerid = 0 AND status <> 'open'";
        $DB->set_field_select(request::TABLE, 'reviewcomment', null, $where, ['c' => $context->instanceid]);
    }
}
