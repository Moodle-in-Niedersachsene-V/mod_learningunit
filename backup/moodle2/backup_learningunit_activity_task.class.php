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
 * Backup task of mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/learningunit/backup/moodle2/backup_learningunit_stepslib.php');

/**
 * Backup task of mod_learningunit.
 */
class backup_learningunit_activity_task extends backup_activity_task {
    /**
     * No particular settings.
     */
    protected function define_my_settings() {
    }

    /**
     * The structure step plus the question bank steps every activity using questions needs.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_learningunit_activity_structure_step('learningunit_structure', 'learningunit.xml'));
        // Include the question categories of the annotated questions and of the module context.
        $this->add_step(new backup_calculate_question_categories('activity_question_categories'));
        $this->add_step(new backup_delete_temp_questions('clean_temp_questions'));
    }

    /**
     * Encode links to the module in content.
     *
     * @param string $content The content.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace("/({$base}\/mod\/learningunit\/index.php\?id=)([0-9]+)/", '$@LEARNINGUNITINDEX*$2@$', $content);
        $content = preg_replace("/({$base}\/mod\/learningunit\/view.php\?id=)([0-9]+)/", '$@LEARNINGUNITVIEWBYID*$2@$', $content);
        return $content;
    }
}
