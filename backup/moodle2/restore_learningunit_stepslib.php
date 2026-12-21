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
class restore_learningunit_activity_structure_step extends restore_questions_activity_structure_step {
    /** @var stdClass|null The attempt waiting for its new question usage id. */
    protected $currentattempt = null;

    /**
     * Define the paths to restore.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $paths = [
            new restore_path_element('learningunit', '/activity/learningunit'),
            new restore_path_element('learningunit_page', '/activity/learningunit/pages/page'),
        ];
        $block = new restore_path_element('learningunit_block', '/activity/learningunit/pages/page/blocks/block');
        $paths[] = $block;
        $this->add_question_references($block, $paths);

        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('learningunit_view', '/activity/learningunit/pages/page/views/view');
            $paths[] = new restore_path_element(
                'learningunit_text',
                '/activity/learningunit/pages/page/blocks/block/learnertexts/learnertext'
            );
            $attempt = new restore_path_element('learningunit_attempt', '/activity/learningunit/attempts/attempt');
            $paths[] = $attempt;
            $this->add_question_usages($attempt, $paths);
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
        $data->width = \mod_learningunit\local\block_layout::clean($data->width ?? \mod_learningunit\local\block_layout::FULL);
        // phpcs:ignore moodle.Commenting.InlineComment
        $newid = $DB->insert_record('learningunit_block', $data); // nosemgrep: moodle-fehlender-sesskey
        $this->set_mapping('learningunit_block', $oldid, $newid, true);
    }

    /**
     * Restore the question reference of a question block.
     *
     * The core implementation assumes quiz slots; here the item is the block.
     *
     * @param array $data The data.
     */
    public function process_question_reference($data) {
        global $DB;
        $data = (object) $data;
        $data->usingcontextid = $this->get_mappingid('context', $data->usingcontextid);
        $data->itemid = $this->get_new_parentid('learningunit_block');
        $entryid = $this->get_mappingid('question_bank_entry', $data->questionbankentryid);
        if ($entryid) {
            $data->questionbankentryid = $entryid;
        }
        // phpcs:ignore moodle.Commenting.InlineComment
        $DB->insert_record('question_references', $data); // nosemgrep: moodle-fehlender-sesskey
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
     * Restore the text of a learner in a free text block.
     *
     * @param array $data The data.
     */
    protected function process_learningunit_text($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $data->learningunitid = $this->get_new_parentid('learningunit');
        $data->blockid = $this->get_new_parentid('learningunit_block');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid || !$data->blockid) {
            return;
        }
        $data->feedbackby = $data->feedbackby ? (int) $this->get_mappingid('user', $data->feedbackby) : 0;
        // phpcs:ignore moodle.Commenting.InlineComment
        $newid = $DB->insert_record('learningunit_text', $data); // nosemgrep: moodle-fehlender-sesskey
        $this->set_mapping('learningunit_text', $oldid, $newid);
    }

    /**
     * Remember an attempt; it is inserted when its question usage has been restored.
     *
     * @param array $data The data.
     */
    protected function process_learningunit_attempt($data) {
        $data = (object) $data;
        $data->learningunitid = $this->get_new_parentid('learningunit');
        $data->userid = $this->get_mappingid('user', $data->userid, 0);
        $this->currentattempt = $data->userid ? $data : null;
    }

    /**
     * Insert the remembered attempt with the id of its restored question usage.
     *
     * @param int $newusageid The new question usage id.
     */
    protected function inform_new_usage_id($newusageid) {
        global $DB;
        if ($this->currentattempt === null) {
            return;
        }
        $data = $this->currentattempt;
        $data->uniqueid = $newusageid;
        // phpcs:ignore moodle.Commenting.InlineComment
        $DB->insert_record('learningunit_attempt', $data); // nosemgrep: moodle-fehlender-sesskey
        $this->currentattempt = null;
    }

    /**
     * Restore files and map the block ids in the attempt layouts.
     */
    protected function after_execute() {
        global $DB;
        parent::after_execute();
        $this->add_related_files('mod_learningunit', 'intro', null);
        $this->add_related_files('mod_learningunit', 'block', 'learningunit_block');

        $unitid = $this->get_new_parentid('learningunit');

        // Page rules point to pages: map them to the new page ids.
        $pages = $DB->get_records('learningunit_page', ['learningunitid' => $unitid], '', 'id, rulesource, rulepass, rulefail');
        foreach ($pages as $page) {
            $update = ['id' => $page->id];
            foreach (['rulesource', 'rulepass', 'rulefail'] as $field) {
                $old = (int) $page->$field;
                if ($old > 0) {
                    $update[$field] = (int) $this->get_mappingid('learningunit_page', $old);
                }
            }
            if (count($update) > 1) {
                // phpcs:ignore moodle.Commenting.InlineComment
                $DB->update_record('learningunit_page', (object) $update); // nosemgrep: moodle-fehlender-sesskey
            }
        }

        $attempts = $DB->get_records('learningunit_attempt', ['learningunitid' => $unitid], '', 'id, layout');
        foreach ($attempts as $attempt) {
            $layout = [];
            foreach (\mod_learningunit\local\attempt_manager::decode_layout($attempt->layout) as $oldblockid => $slot) {
                $newblockid = $this->get_mappingid('learningunit_block', $oldblockid);
                if ($newblockid) {
                    $layout[$newblockid] = $slot;
                }
            }
            $where = ['id' => $attempt->id];
            // phpcs:ignore moodle.Commenting.InlineComment
            $DB->set_field('learningunit_attempt', 'layout', json_encode($layout), $where); // nosemgrep: moodle-fehlender-sesskey
        }
    }
}
