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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for pages and blocks of a learning unit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(content_manager::class)]
final class content_manager_test extends \advanced_testcase {
    /** @var \stdClass The learning unit. */
    private \stdClass $unit;

    /** @var content_manager The manager of the unit. */
    private content_manager $manager;

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $this->manager = new content_manager($this->unit, \context_module::instance($this->unit->cmid));
    }

    /**
     * Pages are added at the end and keep their order.
     */
    public function test_pages_are_added_in_order(): void {
        $first = $this->manager->add_page('First');
        $second = $this->manager->add_page('Second');

        $this->assertSame([$first, $second], array_map('intval', array_keys($this->manager->get_pages())));
    }

    /**
     * Moving a page up swaps it with its neighbour; moving the first page up changes nothing.
     */
    public function test_move_page(): void {
        $first = $this->manager->add_page('First');
        $second = $this->manager->add_page('Second');

        $this->manager->move_page($second, -1);
        $this->assertSame([$second, $first], array_map('intval', array_keys($this->manager->get_pages())));

        $this->manager->move_page($second, -1);
        $this->assertSame([$second, $first], array_map('intval', array_keys($this->manager->get_pages())));
    }

    /**
     * Deleting a page removes its blocks and closes the gap in the order.
     */
    public function test_delete_page_removes_blocks(): void {
        global $DB;
        $first = $this->manager->add_page('First');
        $second = $this->manager->add_page('Second');
        $blockid = $this->manager->add_block($first, block_types::TEXT);

        $this->manager->delete_page($first);

        $this->assertFalse($DB->record_exists('learningunit_block', ['id' => $blockid]));
        $pages = $this->manager->get_pages();
        $this->assertSame([$second], array_map('intval', array_keys($pages)));
        $this->assertEquals(1, $pages[$second]->sortorder);
    }

    /**
     * Block content is saved and blocks can be reordered.
     */
    public function test_blocks_are_saved_and_moved(): void {
        $pageid = $this->manager->add_page('Page');
        $text = $this->manager->add_block($pageid, block_types::TEXT);
        $note = $this->manager->add_block($pageid, block_types::NOTE);
        $this->manager->update_block($note, '<p>Remember this</p>', FORMAT_HTML);

        $this->manager->move_block($note, -1);

        $blocks = $this->manager->get_blocks($pageid);
        $this->assertSame([$note, $text], array_map('intval', array_keys($blocks)));
        $this->assertSame('<p>Remember this</p>', $blocks[$note]->content);
        $this->assertSame(block_types::NOTE, $blocks[$note]->type);
    }

    /**
     * An unknown block type is refused.
     */
    public function test_unknown_block_type_is_refused(): void {
        $pageid = $this->manager->add_page('Page');

        $this->expectException(\moodle_exception::class);
        $this->manager->add_block($pageid, 'script');
    }

    /**
     * Pages and blocks of another unit cannot be reached through this unit.
     */
    public function test_content_of_other_unit_is_refused(): void {
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $othermanager = new content_manager($other, \context_module::instance($other->cmid));
        $otherpage = $othermanager->add_page('Other');
        $otherblock = $othermanager->add_block($otherpage, block_types::TEXT);

        try {
            $this->manager->get_block($otherblock);
            $this->fail('A block of another unit must not be returned.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:blocknotfound', $e->errorcode);
        }
        $this->expectException(\moodle_exception::class);
        $this->manager->delete_page($otherpage);
    }

    /**
     * Every change raises a content_updated event.
     */
    public function test_changes_raise_events(): void {
        $sink = $this->redirectEvents();

        $pageid = $this->manager->add_page('Page');
        $this->manager->update_page($pageid, 'Renamed');

        $events = $sink->get_events();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(event\content_updated::class, $events[0]);
        $this->assertSame('pagecreated', $events[0]->other['action']);
        $this->assertSame('pageupdated', $events[1]->other['action']);
    }
}
