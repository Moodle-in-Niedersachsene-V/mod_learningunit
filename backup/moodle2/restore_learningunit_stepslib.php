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
 * Restore structure of mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restore structure of mod_learningunit.
 *
 * The inserts below run inside Moodle's restore process, not in an HTTP
 * request; no session key applies.
 */
class restore_learningunit_activity_structure_step extends restore_activity_structure_step {
    /**
     * Define the paths to restore.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [
            new restore_path_element('learningunit', '/activity/learningunit'),
            new restore_path_element('learningunit_page', '/activity/learningunit/pages/page'),
            new restore_path_element('learningunit_block', '/activity/learningunit/pages/page/blocks/block'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('learningunit_view', '/activity/learningunit/pages/page/views/view');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the unit.
     *
     * @param array $data The data.
     */
    protected function process_learningunit($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        // phpcs:ignore moodle.Commenting.InlineComment
        $newid = $DB->insert_record('learningunit', $data); // nosemgrep: moodle-fehlender-sesskey
        $this->apply_activity_instance($newid);
    }

    /**
     * Restore a page.
     *
     * @param array $data The data.
     */
    protected function process_learningunit_page($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->learningunitid = $this->get_new_parentid('learningunit');
        // phpcs:ignore moodle.Commenting.InlineComment
        $newid = $DB->insert_record('learningunit_page', $data); // nosemgrep: moodle-fehlender-sesskey
        $this->set_mapping('learningunit_page', $oldid, $newid);
    }

    /**
     * Restore a block.
     *
     * @param array $data The data.
     */
    protected function process_learningunit_block($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->pageid = $this->get_new_parentid('learningunit_page');
        // phpcs:ignore moodle.Commenting.InlineComment
        $newid = $DB->insert_record('learningunit_block', $data); // nosemgrep: moodle-fehlender-sesskey
        $this->set_mapping('learningunit_block', $oldid, $newid, true);
    }

    /**
     * Restore a progress record.
     *
     * @param array $data The data.
     */
    protected function process_learningunit_view($data) {
        global $DB;
        $data = (object) $data;
        $data->learningunitid = $this->get_new_parentid('learningunit');
        $data->pageid = $this->get_new_parentid('learningunit_page');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        // phpcs:ignore moodle.Commenting.InlineComment
        $DB->insert_record('learningunit_progress', $data); // nosemgrep: moodle-fehlender-sesskey
    }

    /**
     * Restore the files.
     */
    protected function after_execute() {
        $this->add_related_files('mod_learningunit', 'intro', null);
        $this->add_related_files('mod_learningunit', 'block', 'learningunit_block');
    }
}
