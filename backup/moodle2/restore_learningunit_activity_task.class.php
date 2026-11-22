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
 * Restore task of mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/learningunit/backup/moodle2/restore_learningunit_stepslib.php');

/**
 * Restore task of mod_learningunit.
 */
class restore_learningunit_activity_task extends restore_activity_task {
    /**
     * No particular settings.
     */
    protected function define_my_settings() {
    }

    /**
     * One structure step.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_learningunit_activity_structure_step('learningunit_structure', 'learningunit.xml'));
    }

    /**
     * Content that may contain encoded links.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('learningunit', ['intro'], 'learningunit'),
            new restore_decode_content('learningunit_block', ['content'], 'learningunit_block'),
        ];
    }

    /**
     * Rules to decode links.
     *
     * @return restore_decode_rule[]
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('LEARNINGUNITINDEX', '/mod/learningunit/index.php?id=$1', 'course'),
            new restore_decode_rule('LEARNINGUNITVIEWBYID', '/mod/learningunit/view.php?id=$1', 'course_module'),
        ];
    }

    /**
     * Log rules for the activity (legacy logs are not used).
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules() {
        return [];
    }

    /**
     * Log rules for the course (legacy logs are not used).
     *
     * @return restore_log_rule[]
     */
    public static function define_restore_log_rules_for_course() {
        return [];
    }
}
