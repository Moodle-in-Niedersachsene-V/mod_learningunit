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

namespace mod_learningunit\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider of mod_learningunit: which pages a user has viewed.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the stored personal data.
     *
     * @param collection $collection The collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('learningunit_progress', [
            'userid' => 'privacy:metadata:learningunit_progress:userid',
            'pageid' => 'privacy:metadata:learningunit_progress:pageid',
            'timeviewed' => 'privacy:metadata:learningunit_progress:timeviewed',
        ], 'privacy:metadata:learningunit_progress');
        return $collection;
    }

    /**
     * Contexts with data of a user.
     *
     * @param int $userid The user id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = 'SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_progress} lp ON lp.learningunitid = cm.instance
                 WHERE lp.userid = :userid';
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'learningunit',
            'userid' => $userid,
        ]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist The user list.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = 'SELECT lp.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_progress} lp ON lp.learningunitid = cm.instance
                 WHERE cm.id = :cmid';
        $userlist->add_from_sql('userid', $sql, ['modname' => 'learningunit', 'cmid' => $context->instanceid]);
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $unitid = self::get_unitid($context);
            if (!$unitid) {
                continue;
            }
            $sql = 'SELECT p.title, p.sortorder, lp.timeviewed
                      FROM {learningunit_progress} lp
                      JOIN {learningunit_page} p ON p.id = lp.pageid
                     WHERE lp.learningunitid = :unitid AND lp.userid = :userid
                  ORDER BY p.sortorder';
            $records = $DB->get_records_sql($sql, ['unitid' => $unitid, 'userid' => $userid]);
            if (!$records) {
                continue;
            }
            $views = [];
            foreach ($records as $record) {
                $views[] = [
                    'page' => format_string($record->title, true, ['context' => $context]),
                    'timeviewed' => transform::datetime($record->timeviewed),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:path:progress', 'mod_learningunit')],
                (object) ['views' => $views]
            );
        }
    }

    /**
     * Delete the data of all users in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $unitid = self::get_unitid($context);
        if ($unitid) {
            $DB->delete_records('learningunit_progress', ['learningunitid' => $unitid]);
        }
    }

    /**
     * Delete the data of one user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $unitid = self::get_unitid($context);
            if ($unitid) {
                $DB->delete_records('learningunit_progress', ['learningunitid' => $unitid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Delete the data of several users in one context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $unitid = self::get_unitid($userlist->get_context());
        $userids = $userlist->get_userids();
        if (!$unitid || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['unitid'] = $unitid;
        $DB->delete_records_select('learningunit_progress', "learningunitid = :unitid AND userid $insql", $params);
    }

    /**
     * Instance id of the learning unit of a module context, or 0.
     *
     * @param \context $context The context.
     * @return int
     */
    private static function get_unitid(\context $context): int {
        if (!$context instanceof \context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('learningunit', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }
}
