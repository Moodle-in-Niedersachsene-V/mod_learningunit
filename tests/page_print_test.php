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
use mod_learningunit\local\flashcards;
use mod_learningunit\local\page_print;
use mod_learningunit\local\worksheet;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for printing a whole page.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(page_print::class)]
final class page_print_test extends \advanced_testcase {
    /**
     * All blocks of a page are printed in their order; the solution fills in answers.
     */
    public function test_page(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Owls');

        $text = $manager->add_block($pageid, block_types::TEXT);
        $manager->update_block($text, '<p>Owls hunt at night.</p>', FORMAT_HTML);
        $note = $manager->add_block($pageid, block_types::NOTE);
        $manager->update_block($note, '<p>Remember the owl.</p>', FORMAT_HTML);
        $sheet = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $sheet, ['html' => '<p>The owl eats [[mice]].</p>'], 'Sheet');
        $cards = $manager->add_block($pageid, block_types::FLASHCARDS);
        $manager->update_block($cards, flashcards::encode([['front' => 'Eule', 'back' => 'owl']], false), FORMAT_PLAIN);

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);
        $question = $generator->create_question('truefalse', null, ['category' => $category->id]);
        $entryid = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
        $quiz = $manager->add_block($pageid, block_types::QUESTION);
        $manager->set_block_question($quiz, $entryid);

        $empty = page_print::page_html($manager, $context, $pageid, false);
        $this->assertLessThan(strpos($empty, 'Remember the owl'), strpos($empty, 'Owls hunt at night'));
        $this->assertStringContainsString('mod-learningunit-print-note', $empty);
        $this->assertStringContainsString('Eule', $empty);
        $this->assertStringNotContainsString('owl</td>', $empty);
        $this->assertStringNotContainsString('mice', $empty);
        $this->assertStringContainsString(get_string('print:task', 'mod_learningunit', 2), $empty);
        $this->assertStringNotContainsString("\u{2612}", $empty);

        $solution = page_print::page_html($manager, $context, $pageid, true);
        $this->assertStringContainsString('mice', $solution);
        $this->assertStringContainsString('owl</td>', $solution);
        $this->assertStringContainsString("\u{2612}", $solution);
    }

    /**
     * Multiple choice and short answer questions show options, lines and the solution.
     */
    public function test_questions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $context->id]);

        $multichoice = $generator->create_question('multichoice', 'one_of_four', ['category' => $category->id]);
        $html = page_print::question_html((int) $multichoice->id, $context, false);
        $this->assertSame(4, substr_count($html, 'mod-learningunit-print-option'));
        $this->assertStringContainsString("\u{2612}", page_print::question_html((int) $multichoice->id, $context, true));

        $shortanswer = $generator->create_question('shortanswer', null, ['category' => $category->id]);
        $empty = page_print::question_html((int) $shortanswer->id, $context, false);
        $this->assertStringContainsString('mod-learningunit-print-line', $empty);
        $this->assertStringContainsString('frog', page_print::question_html((int) $shortanswer->id, $context, true));
    }
}
