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

use mod_learningunit\local\ai_assistant;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\flashcards;
use mod_learningunit\local\package;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for flashcards.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(flashcards::class)]
final class flashcards_test extends \advanced_testcase {
    /**
     * Lines with semicolon or tab become cards; invalid lines are reported.
     */
    public function test_parse_list(): void {
        $result = flashcards::parse_list("Haus ; house\n\nBaum\ttree\nE = mc²; energy; mass\n<b>Hund</b> ; dog");
        $this->assertSame([], $result['errors']);
        $this->assertSame([
            ['front' => 'Haus', 'back' => 'house'],
            ['front' => 'Baum', 'back' => 'tree'],
            ['front' => 'E = mc²', 'back' => 'energy; mass'],
            ['front' => 'Hund', 'back' => 'dog'],
        ], $result['cards']);

        $errors = flashcards::parse_list("only front\n ; back\n" . str_repeat('x', 301) . ' ; y')['errors'];
        $this->assertCount(3, $errors);
        $this->assertNotEmpty(flashcards::parse_list("  \n")['errors']);
    }

    /**
     * Stored cards survive encoding and the list of the form.
     */
    public function test_encode_and_format(): void {
        $cards = [['front' => 'a;b', 'back' => 'c'], ['front' => 'd', 'back' => 'e']];
        $deck = flashcards::decode(flashcards::encode($cards, false));
        $this->assertSame($cards, $deck['cards']);
        $this->assertFalse($deck['shuffle']);
        $this->assertSame($cards, flashcards::parse_list(flashcards::format_list($cards))['cards']);
        $this->assertSame(['cards' => [], 'shuffle' => true], flashcards::decode('not json'));
    }

    /**
     * The cards are rendered as a list that works without JavaScript; text is escaped.
     */
    public function test_render(): void {
        $this->resetAfterTest();
        $content = flashcards::encode([['front' => '<script>x</script>Haus', 'back' => 'house']], true);
        $html = flashcards::render($content, fn(string $text): string => s($text));
        $this->assertStringContainsString('lu-flashcards', $html);
        $this->assertStringContainsString('<summary class="lu-fc-front">', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('data-shuffle="1"', $html);
        $this->assertStringContainsString('{known}', html_entity_decode($html));
        $this->assertSame('', flashcards::render('', fn(string $text): string => s($text)));
    }

    /**
     * Cards from the AI: numbering and other lines are dropped; the prompt guards the material.
     */
    public function test_ai(): void {
        $fence = "\x60\x60\x60";
        $raw = "Here are your cards:\n{$fence}\n1. Haus ; house\n- **Baum** ; tree\nno card\n{$fence}";
        $this->assertSame(
            [['front' => 'Haus', 'back' => 'house'], ['front' => 'Baum', 'back' => 'tree']],
            ai_assistant::parse_flashcards($raw)
        );
        $prompt = ai_assistant::build_flashcards_prompt('Vocabulary', 99, 'Class 5', 'Page text', ['Haus']);
        $this->assertStringContainsString('exactly ' . ai_assistant::MAX_FLASHCARDS . ' cards', $prompt);
        $this->assertStringContainsString("<page_content>\nPage text\n</page_content>", $prompt);
        $this->assertStringContainsString('Haus', $prompt);
    }

    /**
     * Flashcards are a block type, are previewed and travel with the package.
     */
    public function test_block_and_package(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Cards');
        $blockid = $manager->add_block($pageid, block_types::FLASHCARDS);
        $content = flashcards::encode([['front' => 'Haus', 'back' => 'house']], false);
        $manager->update_block($blockid, $content, FORMAT_PLAIN);
        $this->assertStringContainsString('Haus', flashcards::preview($content));

        $file = package::export($unit, $context, $course);
        $target = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $targetcontext = \context_module::instance($target->cmid);
        $targetmanager = new content_manager($target, $targetcontext);
        package::import($file, $target, $targetcontext, $course, false);
        $pages = $targetmanager->get_pages();
        $blocks = array_values($targetmanager->get_blocks((int) array_key_first($pages)));
        $this->assertSame(block_types::FLASHCARDS, $blocks[0]->type);
        $this->assertSame($content, $blocks[0]->content);
    }
}
