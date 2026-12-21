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

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\package;
use mod_learningunit\local\page_print;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\scorm_export;
use mod_learningunit\local\textentry;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for free text blocks.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(textentry::class)]
final class textentry_test extends \advanced_testcase {
    /**
     * Settings are cleaned and limited.
     */
    public function test_settings(): void {
        $this->assertSame(
            ['task' => '', 'placeholder' => '', 'rows' => textentry::DEFAULT_ROWS, 'maxchars' => 0],
            textentry::decode('not json')
        );
        $settings = textentry::decode(textentry::encode([
            'task' => "Line one\r\nLine two\x07",
            'placeholder' => "  Write\n here  ",
            'rows' => 99,
            'maxchars' => 999999,
        ]));
        $this->assertSame("Line one\nLine two", $settings['task']);
        $this->assertSame('Write here', $settings['placeholder']);
        $this->assertSame(textentry::MAX_ROWS, $settings['rows']);
        $this->assertSame(textentry::MAX_CHARS, $settings['maxchars']);
        $this->assertSame(textentry::MIN_ROWS, textentry::clean_settings(['rows' => 0])['rows']);
        $this->assertSame(textentry::MAX_CHARS, textentry::limit(textentry::clean_settings([])));
        $this->assertSame(50, textentry::limit(textentry::clean_settings(['maxchars' => 50])));
    }

    /**
     * Texts are plain text: shortened, without control characters, counted in words.
     */
    public function test_clean_and_count(): void {
        $this->assertSame('Grüße', textentry::clean_text("Grüße\x00 \n\n", 100));
        $this->assertSame('abc', textentry::clean_text('abcdef', 3));
        $this->assertSame(0, textentry::count_words("  \n "));
        $this->assertSame(4, textentry::count_words("Plants need\nlight, water."));
        $this->assertSame("a &lt;b&gt;<br>\nc", textentry::text_html("a <b>\nc"));
    }

    /**
     * Saving, updating and removing texts; feedback keeps the record.
     */
    public function test_save_text_and_feedback(): void {
        global $DB;
        $this->resetAfterTest();
        [$unit, $context, $manager, $blockid] = $this->create_unit(['maxchars' => 10]);
        $user = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_user();
        $block = $manager->get_block($blockid);

        $this->assertNull(textentry::save_text($block, (int) $unit->id, (int) $user->id, '   '));
        $record = textentry::save_text($block, (int) $unit->id, (int) $user->id, 'Hello world, this is long');
        $this->assertSame('Hello worl', $record->text);
        $record = textentry::save_text($block, (int) $unit->id, (int) $user->id, 'Hi');
        $this->assertSame('Hi', textentry::get_text($blockid, (int) $user->id)->text);
        $this->assertCount(1, textentry::get_texts($blockid));

        textentry::save_feedback($record, 'Good start', (int) $teacher->id);
        $saved = textentry::get_text($blockid, (int) $user->id);
        $this->assertSame('Good start', $saved->feedback);
        $this->assertEquals($teacher->id, $saved->feedbackby);

        // An empty text with feedback stays, so that the learner still sees the feedback.
        $this->assertNotNull(textentry::save_text($block, (int) $unit->id, (int) $user->id, ''));
        textentry::save_feedback($saved, '', (int) $teacher->id);
        $this->assertNull(textentry::save_text($block, (int) $unit->id, (int) $user->id, ''));
        $this->assertFalse($DB->record_exists(textentry::TABLE, ['blockid' => $blockid]));

        textentry::save_text($block, (int) $unit->id, (int) $user->id, 'Again');
        $manager->delete_block($blockid);
        $this->assertFalse($DB->record_exists(textentry::TABLE, ['learningunitid' => $unit->id]));

        $other = $manager->add_block((int) $block->pageid, block_types::TEXT);
        $this->expectException(\coding_exception::class);
        textentry::save_text($manager->get_block($other), (int) $unit->id, (int) $user->id, 'x');
    }

    /**
     * The view escapes text and feedback; the print view has lines; SCORM gets a field.
     */
    public function test_render(): void {
        $this->resetAfterTest();
        [$unit, $context, $manager, $blockid] = $this->create_unit(['task' => '<b>Task</b>', 'rows' => 3]);
        $block = $manager->get_block($blockid);
        $record = (object) [
            'text' => '<script>alert(1)</script>',
            'feedback' => '<img src=x onerror=alert(2)>',
            'timemodified' => time(),
        ];
        $html = textentry::render($block, $record, true, (int) $unit->cmid);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('form="' . textentry::form_id($blockid) . '"', $html);
        $this->assertStringContainsString('name="sesskey"', $html);
        $this->assertStringContainsString('maxlength="' . textentry::MAX_CHARS . '"', $html);

        $guest = textentry::render($block, null, false, (int) $unit->cmid);
        $this->assertStringNotContainsString('<textarea', $guest);

        $print = page_print::block_html($block, $context, new question_blocks($context), false);
        $this->assertSame(3, substr_count($print, 'mod-learningunit-print-line'));

        $scorm = textentry::render_scorm((string) $block->content, 'b1');
        $this->assertStringContainsString('data-key="b1"', $scorm);
        $this->assertStringContainsString('<textarea', $scorm);
        $this->assertStringContainsString('Task', textentry::preview((string) $block->content));
    }

    /**
     * The block travels with the package and the SCORM package, without the texts of learners.
     */
    public function test_package_and_scorm(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$unit, $context, $manager, $blockid] = $this->create_unit(['task' => 'Describe', 'rows' => 5]);
        $course = get_course($unit->course);
        $user = $this->getDataGenerator()->create_user();
        textentry::save_text($manager->get_block($blockid), (int) $unit->id, (int) $user->id, 'Private text');

        $file = package::export($unit, $context, $course);
        $target = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $targetcontext = \context_module::instance($target->cmid);
        $targetmanager = new content_manager($target, $targetcontext);
        package::import($file, $target, $targetcontext, $course, false);
        $pages = $targetmanager->get_pages();
        $blocks = array_values($targetmanager->get_blocks((int) array_key_first($pages)));
        $this->assertSame(block_types::TEXTENTRY, $blocks[0]->type);
        $this->assertSame('Describe', textentry::decode((string) $blocks[0]->content)['task']);
        $this->assertSame([], textentry::get_texts((int) $blocks[0]->id));

        $zipfile = (new scorm_export($unit, $context, $course))->export();
        $dir = make_request_directory();
        get_file_packer('application/zip')->extract_to_pathname($zipfile, $dir);
        $html = file_get_contents($dir . '/index.html');
        $this->assertStringContainsString('class="lu-textentry"', $html);
        $this->assertStringContainsString('class="lu-print"', $html);
        $this->assertStringNotContainsString('Private text', $html);
    }

    /**
     * A unit with one page and one free text block.
     *
     * @param array $settings Settings of the block.
     * @return array [unit, context, manager, block id]
     */
    private function create_unit(array $settings): array {
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Writing');
        $blockid = $manager->add_block($pageid, block_types::TEXTENTRY);
        $manager->update_block($blockid, textentry::encode($settings), FORMAT_PLAIN);
        return [$unit, $context, $manager, $blockid];
    }
}
