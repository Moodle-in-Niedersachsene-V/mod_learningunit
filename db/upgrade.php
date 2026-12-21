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
 * Upgrade steps for mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade mod_learningunit.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_learningunit_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026112203) {
        // Grade and the page rule for question blocks.
        $table = new xmldb_table('learningunit');
        $field = new xmldb_field('grade', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '100', 'completionallpages');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('requireanswered', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'grade');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Attempts with the question usage of each user.
        $table = new xmldb_table('learningunit_attempt');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('learningunitid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('uniqueid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('layout', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('sumgrades', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('maxgrades', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('uniqueid', XMLDB_KEY_FOREIGN_UNIQUE, ['uniqueid'], 'question_usages', ['id']);
        $table->add_index('learningunitid-userid', XMLDB_INDEX_UNIQUE, ['learningunitid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026112203, 'learningunit');
    }

    if ($oldversion < 2026112208) {
        // Navigation mode: guided (0) or free (1).
        $table = new xmldb_table('learningunit');
        $field = new xmldb_field('navigation', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'requireanswered');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026112208, 'learningunit');
    }

    if ($oldversion < 2026112209) {
        // Width of a block: blocks share rows like columns.
        $table = new xmldb_table('learningunit_block');
        $field = new xmldb_field('width', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '12', 'sortorder');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026112209, 'learningunit');
    }

    if ($oldversion < 2026112210) {
        // Page rules (branching) and the completion rule "end of the unit reached".
        $table = new xmldb_table('learningunit_page');
        $fields = [
            new xmldb_field('rulesource', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'sortorder'),
            new xmldb_field('rulethreshold', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0', 'rulesource'),
            new xmldb_field('rulepass', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'rulethreshold'),
            new xmldb_field('rulefail', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'rulepass'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        $table = new xmldb_table('learningunit');
        $field = new xmldb_field('completionend', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'navigation');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026112210, 'learningunit');
    }

    if ($oldversion < 2026112242) {
        // Texts of learners in free text blocks.
        $table = new xmldb_table('learningunit_text');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('learningunitid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('blockid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('text', XMLDB_TYPE_TEXT);
        $table->add_field('feedback', XMLDB_TYPE_TEXT);
        $table->add_field('feedbackby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timefeedback', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('learningunitid', XMLDB_KEY_FOREIGN, ['learningunitid'], 'learningunit', ['id']);
        $table->add_key('blockid', XMLDB_KEY_FOREIGN, ['blockid'], 'learningunit_block', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('blockid-userid', XMLDB_INDEX_UNIQUE, ['blockid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026112242, 'learningunit');
    }

    return true;
}
