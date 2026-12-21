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

namespace mod_learningunit\local;

use mod_learningunit\event\content_updated;

/**
 * Reads and changes the pages and blocks of one learning unit.
 *
 * Every page and block id passed in is checked against this unit, so a
 * caller cannot reach content of another unit by changing an id.
 * Capability checks are the caller's job.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_manager {
    /** @var string File area of block content. */
    public const FILEAREA_BLOCK = 'block';

    /**
     * Create a content manager.
     *
     * @param \stdClass $learningunit The learningunit record.
     * @param \context_module $context The module context.
     */
    public function __construct(
        /** @var \stdClass The learningunit record. */
        private readonly \stdClass $learningunit,
        /** @var \context_module The module context. */
        private readonly \context_module $context,
    ) {
    }

    /**
     * Get the pages in order.
     *
     * @return \stdClass[] Indexed by id.
     */
    public function get_pages(): array {
        global $DB;
        return $DB->get_records('learningunit_page', ['learningunitid' => $this->learningunit->id], 'sortorder ASC, id ASC');
    }

    /**
     * Get one page of this unit.
     *
     * @param int $pageid The page id.
     * @return \stdClass
     * @throws \moodle_exception If the page does not belong to this unit.
     */
    public function get_page(int $pageid): \stdClass {
        global $DB;
        $page = $DB->get_record('learningunit_page', ['id' => $pageid, 'learningunitid' => $this->learningunit->id]);
        if (!$page) {
            throw new \moodle_exception('error:pagenotfound', 'mod_learningunit');
        }
        return $page;
    }

    /**
     * Add a page at the end.
     *
     * @param string $title The page title.
     * @return int The new page id.
     */
    public function add_page(string $title): int {
        global $DB;
        $now = time();
        $sortorder = (int) $DB->get_field(
            'learningunit_page',
            'COALESCE(MAX(sortorder), 0)',
            ['learningunitid' => $this->learningunit->id]
        ) + 1;
        $pageid = $DB->insert_record('learningunit_page', (object) [
            'learningunitid' => $this->learningunit->id,
            'title' => $title,
            'sortorder' => $sortorder,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $this->trigger_event('pagecreated', $pageid);
        return $pageid;
    }

    /**
     * Change the title of a page.
     *
     * @param int $pageid The page id.
     * @param string $title The new title.
     */
    public function update_page(int $pageid, string $title): void {
        global $DB;
        $page = $this->get_page($pageid);
        $DB->update_record('learningunit_page', (object) [
            'id' => $page->id,
            'title' => $title,
            'timemodified' => time(),
        ]);
        $this->trigger_event('pageupdated', $page->id);
    }

    /**
     * Set or remove the rule of a page.
     *
     * @param int $pageid The page.
     * @param int $sourceid Page whose questions decide, 0 to remove the rule.
     * @param int $threshold Required marks in percent (0 to 100).
     * @param int $pass Target when reached: page id, page_rules::NEXT or page_rules::END.
     * @param int $fail Target otherwise.
     * @throws \moodle_exception If a page does not belong to this unit or the source lies after the page.
     */
    public function set_page_rule(int $pageid, int $sourceid, int $threshold, int $pass, int $fail): void {
        global $DB;
        $page = $this->get_page($pageid);
        $record = (object) [
            'id' => $page->id,
            'rulesource' => 0,
            'rulethreshold' => 0,
            'rulepass' => page_rules::NEXT,
            'rulefail' => page_rules::NEXT,
            'timemodified' => time(),
        ];
        if ($sourceid > 0) {
            $source = $this->get_page($sourceid);
            if ((int) $source->sortorder > (int) $page->sortorder) {
                throw new \moodle_exception('error:rulesourceafterpage', 'mod_learningunit');
            }
            foreach ([$pass, $fail] as $target) {
                if ($target > 0) {
                    $this->get_page($target);
                }
                if ($target === (int) $page->id || $target < page_rules::END) {
                    throw new \moodle_exception('error:ruletarget', 'mod_learningunit');
                }
            }
            $record->rulesource = $source->id;
            $record->rulethreshold = max(0, min(100, $threshold));
            $record->rulepass = $pass;
            $record->rulefail = $fail;
        }
        $DB->update_record('learningunit_page', $record);
        $this->trigger_event('pageupdated', $page->id);
    }

    /**
     * Delete a page with its blocks, files and progress records.
     *
     * @param int $pageid The page id.
     */
    public function delete_page(int $pageid): void {
        global $DB;
        $page = $this->get_page($pageid);
        $transaction = $DB->start_delegated_transaction();
        foreach ($this->get_blocks($page->id) as $block) {
            $this->delete_block_files($block->id);
            (new question_blocks($this->context))->delete_reference($block->id);
            textentry::delete_for_block((int) $block->id);
        }
        $DB->delete_records('learningunit_block', ['pageid' => $page->id]);
        $DB->delete_records('learningunit_progress', ['pageid' => $page->id]);
        $DB->delete_records('learningunit_page', ['id' => $page->id]);
        // Rules that use the deleted page: as source the rule is removed, as target it becomes "next page".
        $params = ['learningunitid' => $this->learningunit->id, 'pageid' => $page->id];
        $DB->execute(
            'UPDATE {learningunit_page} SET rulesource = 0, rulethreshold = 0, rulepass = 0, rulefail = 0
              WHERE learningunitid = :learningunitid AND rulesource = :pageid',
            $params
        );
        foreach (['rulepass', 'rulefail'] as $field) {
            $DB->set_field('learningunit_page', $field, page_rules::NEXT, [
                'learningunitid' => $this->learningunit->id,
                $field => $page->id,
            ]);
        }
        $this->renumber('learningunit_page', ['learningunitid' => $this->learningunit->id]);
        $transaction->allow_commit();
        $this->trigger_event('pagedeleted', $page->id);
    }

    /**
     * Move a page one position up or down.
     *
     * @param int $pageid The page id.
     * @param int $direction -1 for up, 1 for down.
     */
    public function move_page(int $pageid, int $direction): void {
        $page = $this->get_page($pageid);
        $this->swap('learningunit_page', ['learningunitid' => $this->learningunit->id], $page->id, $direction);
        $this->trigger_event('pageupdated', $page->id);
    }

    /**
     * Get the blocks of a page in order.
     *
     * @param int $pageid The page id.
     * @return \stdClass[] Indexed by id.
     */
    public function get_blocks(int $pageid): array {
        global $DB;
        $page = $this->get_page($pageid);
        return $DB->get_records('learningunit_block', ['pageid' => $page->id], 'sortorder ASC, id ASC');
    }

    /**
     * Get one block of this unit.
     *
     * @param int $blockid The block id.
     * @return \stdClass
     * @throws \moodle_exception If the block does not belong to this unit.
     */
    public function get_block(int $blockid): \stdClass {
        global $DB;
        $sql = 'SELECT b.*
                  FROM {learningunit_block} b
                  JOIN {learningunit_page} p ON p.id = b.pageid
                 WHERE b.id = :blockid AND p.learningunitid = :learningunitid';
        $block = $DB->get_record_sql($sql, ['blockid' => $blockid, 'learningunitid' => $this->learningunit->id]);
        if (!$block) {
            throw new \moodle_exception('error:blocknotfound', 'mod_learningunit');
        }
        return $block;
    }

    /**
     * Add an empty block at the end of a page.
     *
     * The content is saved afterwards with update_block(), because the editor
     * needs the block id for its files.
     *
     * @param int $pageid The page id.
     * @param string $type A block type from block_types.
     * @return int The new block id.
     */
    public function add_block(int $pageid, string $type): int {
        global $DB;
        if (!block_types::is_valid($type)) {
            throw new \moodle_exception('error:invalidblocktype', 'mod_learningunit');
        }
        $page = $this->get_page($pageid);
        $now = time();
        $sortorder = (int) $DB->get_field(
            'learningunit_block',
            'COALESCE(MAX(sortorder), 0)',
            ['pageid' => $page->id]
        ) + 1;
        $blockid = $DB->insert_record('learningunit_block', (object) [
            'pageid' => $page->id,
            'type' => $type,
            'content' => '',
            'contentformat' => FORMAT_HTML,
            'sortorder' => $sortorder,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $this->trigger_event('blockcreated', $blockid);
        return $blockid;
    }

    /**
     * Link a question block to a question of the unit's question bank.
     *
     * @param int $blockid The block id.
     * @param int $entryid The question bank entry id.
     */
    public function set_block_question(int $blockid, int $entryid): void {
        $block = $this->get_block($blockid);
        if (!block_types::has_question($block->type)) {
            throw new \moodle_exception('error:invalidblocktype', 'mod_learningunit');
        }
        (new question_blocks($this->context))->set_question($block->id, $entryid);
        $this->trigger_event('blockupdated', $block->id);
    }

    /**
     * Get the blocks of a page that are linked to a question (question and worksheet), in order.
     *
     * @param int $pageid The page id.
     * @return \stdClass[] Indexed by id.
     */
    public function get_question_blocks(int $pageid): array {
        return array_filter(
            $this->get_blocks($pageid),
            fn(\stdClass $block): bool => block_types::has_question($block->type)
        );
    }

    /**
     * Get all blocks of the unit that are linked to a question, in page and block order.
     *
     * @return \stdClass[] Indexed by id.
     */
    public function get_all_question_blocks(): array {
        global $DB;
        $sql = 'SELECT b.*
                  FROM {learningunit_block} b
                  JOIN {learningunit_page} p ON p.id = b.pageid
                 WHERE p.learningunitid = :learningunitid AND b.type IN (:question, :worksheet)
              ORDER BY p.sortorder, b.sortorder, b.id';
        return $DB->get_records_sql($sql, [
            'learningunitid' => $this->learningunit->id,
            'question' => block_types::QUESTION,
            'worksheet' => block_types::WORKSHEET,
        ]);
    }

    /**
     * Set the width of a block on the page.
     *
     * @param int $blockid The block id.
     * @param int $width One of the widths of block_layout; anything else becomes the full width.
     */
    public function set_block_width(int $blockid, int $width): void {
        global $DB;
        $block = $this->get_block($blockid);
        $width = block_layout::clean($width);
        if ((int) ($block->width ?? block_layout::FULL) === $width) {
            return;
        }
        $DB->update_record('learningunit_block', (object) [
            'id' => $block->id,
            'width' => $width,
            'timemodified' => time(),
        ]);
    }

    /**
     * Save the content of a block.
     *
     * @param int $blockid The block id.
     * @param string $content The content (files already moved to the block area).
     * @param int $format The text format.
     */
    public function update_block(int $blockid, string $content, int $format): void {
        global $DB;
        $block = $this->get_block($blockid);
        $DB->update_record('learningunit_block', (object) [
            'id' => $block->id,
            'content' => $content,
            'contentformat' => $format,
            'timemodified' => time(),
        ]);
        $this->trigger_event('blockupdated', $block->id);
    }

    /**
     * Delete a block and its files.
     *
     * @param int $blockid The block id.
     */
    public function delete_block(int $blockid): void {
        global $DB;
        $block = $this->get_block($blockid);
        $this->delete_block_files($block->id);
        (new question_blocks($this->context))->delete_reference($block->id);
        textentry::delete_for_block((int) $block->id);
        $DB->delete_records('learningunit_block', ['id' => $block->id]);
        $this->renumber('learningunit_block', ['pageid' => $block->pageid]);
        $this->trigger_event('blockdeleted', $block->id);
    }

    /**
     * Move a block one position up or down within its page.
     *
     * @param int $blockid The block id.
     * @param int $direction -1 for up, 1 for down.
     */
    public function move_block(int $blockid, int $direction): void {
        $block = $this->get_block($blockid);
        $this->swap('learningunit_block', ['pageid' => $block->pageid], $block->id, $direction);
        $this->trigger_event('blockupdated', $block->id);
    }

    /**
     * Swap a record with its neighbour in the sort order.
     *
     * @param string $table The table.
     * @param array $conditions Conditions selecting the siblings.
     * @param int $id The record to move.
     * @param int $direction -1 for up, 1 for down.
     */
    private function swap(string $table, array $conditions, int $id, int $direction): void {
        global $DB;
        $this->renumber($table, $conditions);
        $ids = array_keys($DB->get_records($table, $conditions, 'sortorder ASC, id ASC', 'id'));
        $position = array_search($id, $ids);
        $target = $position + ($direction < 0 ? -1 : 1);
        if ($position === false || !isset($ids[$target])) {
            return;
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field($table, 'sortorder', $target + 1, ['id' => $ids[$position]]);
        $DB->set_field($table, 'sortorder', $position + 1, ['id' => $ids[$target]]);
        $transaction->allow_commit();
    }

    /**
     * Number the siblings 1, 2, 3 ... without gaps.
     *
     * @param string $table The table.
     * @param array $conditions Conditions selecting the siblings.
     */
    private function renumber(string $table, array $conditions): void {
        global $DB;
        $records = $DB->get_records($table, $conditions, 'sortorder ASC, id ASC', 'id, sortorder');
        $position = 1;
        foreach ($records as $record) {
            if ((int) $record->sortorder !== $position) {
                $DB->set_field($table, 'sortorder', $position, ['id' => $record->id]);
            }
            $position++;
        }
    }

    /**
     * Delete the files of a block.
     *
     * @param int $blockid The block id.
     */
    private function delete_block_files(int $blockid): void {
        get_file_storage()->delete_area_files($this->context->id, 'mod_learningunit', self::FILEAREA_BLOCK, $blockid);
    }

    /**
     * Log a change of the unit content.
     *
     * @param string $action What happened, for example pagecreated.
     * @param int $objectid The page or block id.
     */
    private function trigger_event(string $action, int $objectid): void {
        content_updated::create([
            'objectid' => $this->learningunit->id,
            'context' => $this->context,
            'other' => ['action' => $action, 'itemid' => $objectid],
        ])->trigger();
    }
}
