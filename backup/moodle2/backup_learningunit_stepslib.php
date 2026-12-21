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
 * Backup structure of mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Backup structure of mod_learningunit.
 *
 * Unit, pages, blocks with their question references and, with user data,
 * progress and attempts with their question usages.
 */
class backup_learningunit_activity_structure_step extends backup_questions_activity_structure_step {
    /**
     * Define the structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $unit = new backup_nested_element('learningunit', ['id'], [
            'name', 'intro', 'introformat', 'completionallpages', 'grade', 'requireanswered', 'navigation',
            'completionend', 'timecreated', 'timemodified',
        ]);
        $pages = new backup_nested_element('pages');
        $page = new backup_nested_element('page', ['id'], [
            'title', 'sortorder', 'rulesource', 'rulethreshold', 'rulepass', 'rulefail', 'timecreated', 'timemodified',
        ]);
        $blocks = new backup_nested_element('blocks');
        $block = new backup_nested_element('block', ['id'], [
            'type', 'content', 'contentformat', 'sortorder', 'width', 'timecreated', 'timemodified',
        ]);
        $texts = new backup_nested_element('learnertexts');
        $text = new backup_nested_element('learnertext', ['id'], [
            'userid', 'text', 'feedback', 'feedbackby', 'timecreated', 'timemodified', 'timefeedback',
        ]);
        $views = new backup_nested_element('views');
        $view = new backup_nested_element('view', ['id'], ['userid', 'timeviewed']);
        $attempts = new backup_nested_element('attempts');
        $attempt = new backup_nested_element('attempt', ['id'], [
            'userid', 'uniqueid', 'layout', 'sumgrades', 'maxgrades', 'timecreated', 'timemodified',
        ]);

        $unit->add_child($pages);
        $pages->add_child($page);
        $page->add_child($blocks);
        $blocks->add_child($block);
        $block->add_child($texts);
        $texts->add_child($text);
        $page->add_child($views);
        $views->add_child($view);
        $unit->add_child($attempts);
        $attempts->add_child($attempt);

        $this->add_question_references($block, 'mod_learningunit', 'block');
        $this->add_question_usages($attempt, 'uniqueid');

        $unit->set_source_table('learningunit', ['id' => backup::VAR_ACTIVITYID]);
        $page->set_source_table('learningunit_page', ['learningunitid' => backup::VAR_PARENTID], 'sortorder ASC');
        $block->set_source_table('learningunit_block', ['pageid' => backup::VAR_PARENTID], 'sortorder ASC');
        if ($userinfo) {
            $view->set_source_table('learningunit_progress', ['pageid' => backup::VAR_PARENTID]);
            $text->set_source_table('learningunit_text', ['blockid' => backup::VAR_PARENTID]);
            $attempt->set_source_table('learningunit_attempt', ['learningunitid' => backup::VAR_PARENTID]);
        }

        $view->annotate_ids('user', 'userid');
        $attempt->annotate_ids('user', 'userid');
        $text->annotate_ids('user', 'userid');
        $text->annotate_ids('user', 'feedbackby');
        $unit->annotate_files('mod_learningunit', 'intro', null);
        $block->annotate_files('mod_learningunit', 'block', 'id');

        return $this->prepare_activity_structure($unit);
    }
}
