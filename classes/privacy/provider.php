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
use mod_learningunit\local\attempt_manager;
use mod_learningunit\local\textentry;

/**
 * Privacy provider of mod_learningunit: viewed pages, question attempts and texts of free text blocks.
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
        $collection->add_database_table('learningunit_attempt', [
            'userid' => 'privacy:metadata:learningunit_attempt:userid',
            'sumgrades' => 'privacy:metadata:learningunit_attempt:sumgrades',
            'timecreated' => 'privacy:metadata:learningunit_attempt:timecreated',
            'timemodified' => 'privacy:metadata:learningunit_attempt:timemodified',
        ], 'privacy:metadata:learningunit_attempt');
        $collection->add_database_table('learningunit_text', [
            'userid' => 'privacy:metadata:learningunit_text:userid',
            'text' => 'privacy:metadata:learningunit_text:text',
            'feedback' => 'privacy:metadata:learningunit_text:feedback',
            'feedbackby' => 'privacy:metadata:learningunit_text:feedbackby',
            'timemodified' => 'privacy:metadata:learningunit_text:timemodified',
            'timefeedback' => 'privacy:metadata:learningunit_text:timefeedback',
        ], 'privacy:metadata:learningunit_text');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');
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
             LEFT JOIN {learningunit_progress} lp ON lp.learningunitid = cm.instance AND lp.userid = :userid1
             LEFT JOIN {learningunit_attempt} la ON la.learningunitid = cm.instance AND la.userid = :userid2
                 WHERE lp.id IS NOT NULL OR la.id IS NOT NULL';
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'learningunit',
            'userid1' => $userid,
            'userid2' => $userid,
        ]);
        // Own texts and feedback written as teacher.
        $sql = 'SELECT c.id
                  FROM {context} c
                  JOIN {course_modules} cm ON cm.id = c.instanceid AND c.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_text} lt ON lt.learningunitid = cm.instance
                 WHERE lt.userid = :userid1 OR lt.feedbackby = :userid2';
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'learningunit',
            'userid1' => $userid,
            'userid2' => $userid,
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
        $params = ['modname' => 'learningunit', 'cmid' => $context->instanceid];
        $sql = 'SELECT lp.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_progress} lp ON lp.learningunitid = cm.instance
                 WHERE cm.id = :cmid';
        $userlist->add_from_sql('userid', $sql, $params);
        $sql = 'SELECT la.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_attempt} la ON la.learningunitid = cm.instance
                 WHERE cm.id = :cmid';
        $userlist->add_from_sql('userid', $sql, $params);
        $sql = 'SELECT lt.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_text} lt ON lt.learningunitid = cm.instance
                 WHERE cm.id = :cmid';
        $userlist->add_from_sql('userid', $sql, $params);
        $sql = 'SELECT lt.feedbackby
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {learningunit_text} lt ON lt.learningunitid = cm.instance
                 WHERE cm.id = :cmid AND lt.feedbackby > 0';
        $userlist->add_from_sql('feedbackby', $sql, $params);
    }

    /**
     * Export the data of a user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $unit = self::get_unit($context);
            if (!$unit) {
                continue;
            }
            $sql = 'SELECT p.title, p.sortorder, lp.timeviewed
                      FROM {learningunit_progress} lp
                      JOIN {learningunit_page} p ON p.id = lp.pageid
                     WHERE lp.learningunitid = :unitid AND lp.userid = :userid
                  ORDER BY p.sortorder';
            $records = $DB->get_records_sql($sql, ['unitid' => $unit->id, 'userid' => $userid]);
            if ($records) {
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

            $manager = new attempt_manager($unit, $context);
            $attempt = $manager->get_attempt($userid);
            if ($attempt) {
                $subcontext = [get_string('privacy:path:attempt', 'mod_learningunit')];
                writer::with_context($context)->export_data($subcontext, (object) [
                    'sumgrades' => $attempt->sumgrades,
                    'maxgrades' => $attempt->maxgrades,
                    'timecreated' => transform::datetime($attempt->timecreated),
                    'timemodified' => transform::datetime($attempt->timemodified),
                ]);
                \core_question\privacy\provider::export_question_usage(
                    $userid,
                    $context,
                    $subcontext,
                    (int) $attempt->uniqueid,
                    $manager->get_display_options(),
                    true
                );
            }
            self::export_texts($context, (int) $unit->id, $userid);
        }
    }

    /**
     * Delete the data of all users in a context.
     *
     * @param \context $context The context.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $unit = self::get_unit($context);
        if (!$unit) {
            return;
        }
        (new attempt_manager($unit, $context))->delete_all_attempts();
        $DB->delete_records('learningunit_progress', ['learningunitid' => $unit->id]);
        textentry::delete_for_unit((int) $unit->id);
    }

    /**
     * Delete the data of one user.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $unit = self::get_unit($context);
            if (!$unit) {
                continue;
            }
            (new attempt_manager($unit, $context))->delete_attempt($userid);
            $DB->delete_records('learningunit_progress', ['learningunitid' => $unit->id, 'userid' => $userid]);
            self::delete_texts((int) $unit->id, $userid);
        }
    }

    /**
     * Delete the data of several users in one context.
     *
     * @param approved_userlist $userlist The approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        $unit = self::get_unit($context);
        if (!$unit) {
            return;
        }
        $manager = new attempt_manager($unit, $context);
        foreach ($userlist->get_userids() as $userid) {
            $manager->delete_attempt((int) $userid);
            $DB->delete_records('learningunit_progress', ['learningunitid' => $unit->id, 'userid' => $userid]);
            self::delete_texts((int) $unit->id, (int) $userid);
        }
    }

    /**
     * Export the texts of a user and the feedback the user wrote as teacher.
     *
     * @param \context $context The module context.
     * @param int $unitid Id of the learning unit.
     * @param int $userid The user.
     */
    private static function export_texts(\context $context, int $unitid, int $userid): void {
        global $DB;
        $texts = [];
        foreach ($DB->get_records(textentry::TABLE, ['learningunitid' => $unitid, 'userid' => $userid], 'blockid') as $record) {
            $texts[] = [
                'block' => (int) $record->blockid,
                'text' => (string) $record->text,
                'timecreated' => transform::datetime($record->timecreated),
                'timemodified' => transform::datetime($record->timemodified),
                'feedback' => (string) $record->feedback,
                'timefeedback' => $record->timefeedback ? transform::datetime($record->timefeedback) : '',
            ];
        }
        if ($texts) {
            writer::with_context($context)->export_data(
                [get_string('privacy:path:texts', 'mod_learningunit')],
                (object) ['texts' => $texts]
            );
        }
        $given = [];
        $records = $DB->get_records(textentry::TABLE, ['learningunitid' => $unitid, 'feedbackby' => $userid], 'blockid');
        foreach ($records as $record) {
            $given[] = [
                'block' => (int) $record->blockid,
                'feedback' => (string) $record->feedback,
                'timefeedback' => transform::datetime($record->timefeedback),
            ];
        }
        if ($given) {
            writer::with_context($context)->export_data(
                [get_string('privacy:path:feedbackgiven', 'mod_learningunit')],
                (object) ['feedback' => $given]
            );
        }
    }

    /**
     * Delete the texts of a user; feedback the user wrote stays with the learner, without the author.
     *
     * @param int $unitid Id of the learning unit.
     * @param int $userid The user.
     */
    private static function delete_texts(int $unitid, int $userid): void {
        global $DB;
        textentry::delete_for_unit($unitid, $userid);
        $DB->set_field(textentry::TABLE, 'feedbackby', 0, ['learningunitid' => $unitid, 'feedbackby' => $userid]);
    }

    /**
     * The learning unit of a module context, or null.
     *
     * @param \context $context The context.
     * @return \stdClass|null
     */
    private static function get_unit(\context $context): ?\stdClass {
        global $DB;
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('learningunit', $context->instanceid);
        if (!$cm) {
            return null;
        }
        return $DB->get_record('learningunit', ['id' => $cm->instance]) ?: null;
    }
}
