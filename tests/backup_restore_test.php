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

namespace mod_learningunit;

use mod_learningunit\local\content_manager;
use PHPUnit\Framework\Attributes\CoversNothing;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Duplicating a learning unit runs backup and restore and keeps pages, blocks and files.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Pages, blocks, their order and block files are copied.
     */
    public function test_duplicate_keeps_content(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $unit = $generator->create_module('learningunit', ['course' => $course->id, 'name' => 'Photosynthesis']);
        $unitgenerator = $generator->get_plugin_generator('mod_learningunit');
        $unitgenerator->create_page($unit, 'First', ['<p>Plants need light.</p>']);
        $second = $unitgenerator->create_page($unit, 'Second', ['<p>Oxygen</p>', '<p>Sugar</p>']);

        $context = \context_module::instance($unit->cmid);
        $blockid = (int) $DB->get_field('learningunit_block', 'id', ['pageid' => $second, 'sortorder' => 1]);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => $blockid,
            'filepath' => '/',
            'filename' => 'leaf.txt',
            'userid' => $USER->id,
        ], 'leaf');

        $cm = get_coursemodule_from_id('learningunit', $unit->cmid);
        $newcm = duplicate_module($course, $cm);

        $newunit = $DB->get_record('learningunit', ['id' => $newcm->instance], '*', MUST_EXIST);
        $newmanager = new content_manager($newunit, \context_module::instance($newcm->id));
        $pages = array_values($newmanager->get_pages());
        $this->assertCount(2, $pages);
        $this->assertSame('First', $pages[0]->title);
        $this->assertSame('Second', $pages[1]->title);
        $blocks = array_values($newmanager->get_blocks($pages[1]->id));
        $this->assertSame(['<p>Oxygen</p>', '<p>Sugar</p>'], array_column($blocks, 'content'));

        $files = get_file_storage()->get_area_files(
            \context_module::instance($newcm->id)->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $blocks[0]->id,
            'id',
            false
        );
        $this->assertCount(1, $files);
        $this->assertSame('leaf', reset($files)->get_content());
    }

    /**
     * A question block of the copy refers to the copied question in the copy's question bank.
     */
    public function test_duplicate_keeps_question_block(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $unit = $generator->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => $context->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        $entryid = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Questions');
        $blockid = $manager->add_block($pageid, \mod_learningunit\local\block_types::QUESTION);
        $manager->set_block_question($blockid, $entryid);

        $newcm = duplicate_module($course, get_coursemodule_from_id('learningunit', $unit->cmid));

        $newcontext = \context_module::instance($newcm->id);
        $newunit = $DB->get_record('learningunit', ['id' => $newcm->instance], '*', MUST_EXIST);
        $newmanager = new content_manager($newunit, $newcontext);
        $newblocks = $newmanager->get_all_question_blocks();
        $this->assertCount(1, $newblocks);
        $newblock = reset($newblocks);
        $newentryid = (new \mod_learningunit\local\question_blocks($newcontext))->get_entryid($newblock->id);
        $this->assertNotNull($newentryid);
        $sql = 'SELECT qc.contextid
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qbe.id = ?';
        $this->assertEquals($newcontext->id, $DB->get_field_sql($sql, [$newentryid]));
    }
}
