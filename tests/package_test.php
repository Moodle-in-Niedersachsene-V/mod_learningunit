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

use mod_learningunit\local\block_layout;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\media_block;
use mod_learningunit\local\package;
use mod_learningunit\local\page_rules;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\question_transfer;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for .lu.zip packages and copying questions to the course question bank.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(package::class)]
#[CoversClass(question_transfer::class)]
final class package_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /**
     * Create a course as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Create a unit with a text block (with a file), an image block, a question block and a rule.
     *
     * @return array [unit, context, page ids]
     */
    private function create_source_unit(): array {
        global $DB, $USER;
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $this->course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);

        $first = $manager->add_page('Entry test');
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => $context->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id, 'name' => 'Leaf?']);
        $entryid = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
        $questionblock = $manager->add_block($first, block_types::QUESTION);
        $manager->set_block_question($questionblock, $entryid);

        $second = $manager->add_page('Basics');
        $textblock = $manager->add_block($second, block_types::TEXT);
        $manager->update_block($textblock, '<p>Leaf <img src="@@PLUGINFILE@@/leaf.png" alt="leaf"></p>', FORMAT_HTML);
        $manager->set_block_width($textblock, block_layout::HALF);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => $textblock,
            'filepath' => '/',
            'filename' => 'leaf.png',
            'userid' => $USER->id,
            'author' => 'Jane Doe',
            'license' => 'cc-4.0',
        ], 'png');
        $imageblock = $manager->add_block($second, block_types::IMAGE);
        $manager->update_block(
            $imageblock,
            media_block::encode(block_types::IMAGE, ['alt' => 'A leaf', 'caption' => 'Leaf']),
            FORMAT_PLAIN
        );

        $third = $manager->add_page('Advanced');
        $manager->set_page_rule($first, $first, 80, $third, page_rules::NEXT);
        return [$unit, $context, [$first, $second, $third]];
    }

    /**
     * Export and import: pages, blocks, widths, files, questions and rules arrive in the target unit.
     */
    public function test_export_import(): void {
        global $DB;
        [$unit, $context] = $this->create_source_unit();
        $zipfile = package::export($unit, $context, $this->course);
        $this->assertFileExists($zipfile);
        $this->assertSame('Learning_unit_1.lu.zip', package::filename((object) ['name' => 'Learning unit 1']));

        $target = $this->getDataGenerator()->create_module('learningunit', ['course' => $this->course->id]);
        $targetcontext = \context_module::instance($target->cmid);
        $counts = package::import($zipfile, $target, $targetcontext, $this->course, false);
        $this->assertSame(['pages' => 3, 'blocks' => 3, 'questions' => 1], $counts);

        $manager = new content_manager($target, $targetcontext);
        $pages = array_values($manager->get_pages());
        $this->assertSame(['Entry test', 'Basics', 'Advanced'], array_column($pages, 'title'));

        // Rule: page 1 at least 80 % leads to page 3.
        $this->assertEquals($pages[0]->id, $pages[0]->rulesource);
        $this->assertEquals(80, $pages[0]->rulethreshold);
        $this->assertEquals($pages[2]->id, $pages[0]->rulepass);
        $this->assertEquals(page_rules::NEXT, $pages[0]->rulefail);

        // Question block linked to an imported question of the target unit.
        $questionblock = array_values($manager->get_blocks((int) $pages[0]->id))[0];
        $references = new question_blocks($targetcontext);
        $this->assertSame('Leaf?', $references->get_question_name((int) $questionblock->id));

        // Text block with width and file.
        $blocks = array_values($manager->get_blocks((int) $pages[1]->id));
        $this->assertEquals(block_layout::HALF, $blocks[0]->width);
        $this->assertStringContainsString('@@PLUGINFILE@@/leaf.png', $blocks[0]->content);
        $file = get_file_storage()->get_file(
            $targetcontext->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $blocks[0]->id,
            '/',
            'leaf.png'
        );
        $this->assertNotFalse($file);
        $this->assertSame('cc-4.0', $file->get_license());
        $this->assertSame('A leaf', media_block::decode($blocks[1]->content)['alt']);

        // A second import appends the pages.
        package::import($zipfile, $target, $targetcontext, $this->course, false);
        $this->assertCount(6, $manager->get_pages());
        $this->assertSame(0, (int) $DB->get_field('learningunit', 'navigation', ['id' => $target->id]));
    }

    /**
     * Files that are not packages are rejected.
     */
    public function test_import_rejects_invalid_package(): void {
        $target = $this->getDataGenerator()->create_module('learningunit', ['course' => $this->course->id]);
        $dir = make_request_directory();
        $zipfile = $dir . '/broken.zip';
        get_file_packer('application/zip')->archive_to_pathname(['manifest.json' => ['{"format":"other"}']], $zipfile);
        $this->expectException(\moodle_exception::class);
        package::import($zipfile, $target, \context_module::instance($target->cmid), $this->course, false);
    }

    /**
     * Copying puts all questions of the unit into a new category of the course question bank.
     */
    public function test_copy_to_course_bank(): void {
        global $DB;
        [$unit, $context] = $this->create_source_unit();
        $result = question_transfer::copy_to_course_bank($unit, $context, $this->course);
        $this->assertSame(1, $result['count']);

        $bankcontext = \context_module::instance($result['bankcmid']);
        $category = $DB->get_record('question_categories', ['contextid' => $bankcontext->id, 'name' => $unit->name]);
        $this->assertNotFalse($category);
        $this->assertSame(1, $DB->count_records('question_bank_entries', ['questioncategoryid' => $category->id]));

        // The questions of the unit stay where they are.
        $this->assertCount(1, (new question_blocks($context))->get_latest_questions());
    }

    /**
     * The questions can be copied into a bank chosen by the teacher.
     */
    public function test_copy_to_chosen_bank(): void {
        global $DB;
        [$unit, $context] = $this->create_source_unit();
        $bank = $this->getDataGenerator()->create_module('qbank', ['course' => $this->course->id, 'name' => 'Maths 7a']);
        $banks = question_transfer::get_target_banks($this->course);
        $this->assertArrayHasKey((int) $bank->cmid, $banks);

        $result = question_transfer::copy_to_course_bank($unit, $context, $this->course, (int) $bank->cmid);
        $this->assertSame((int) $bank->cmid, $result['bankcmid']);
        $bankcontext = \context_module::instance($bank->cmid);
        $this->assertTrue($DB->record_exists('question_categories', ['contextid' => $bankcontext->id, 'name' => $unit->name]));

        // Other activities are not accepted as target.
        $this->expectException(\moodle_exception::class);
        question_transfer::copy_to_course_bank($unit, $context, $this->course, (int) $unit->cmid);
    }
}
