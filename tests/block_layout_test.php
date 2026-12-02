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
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');

/**
 * Tests for the width of blocks.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(block_layout::class)]
final class block_layout_test extends \advanced_testcase {
    /**
     * Unknown widths become the full width.
     */
    public function test_clean(): void {
        $this->assertSame(6, block_layout::clean('6'));
        $this->assertSame(block_layout::FULL, block_layout::clean(5));
        $this->assertSame(block_layout::FULL, block_layout::clean(null));
        $this->assertSame([12, 8, 6, 4], block_layout::widths());
    }

    /**
     * New blocks use the full width; the width can be changed and survives duplication.
     */
    public function test_set_block_width(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Columns');
        $blockid = $manager->add_block($pageid, block_types::TEXT);
        $this->assertEquals(block_layout::FULL, $manager->get_block($blockid)->width);

        $manager->set_block_width($blockid, block_layout::HALF);
        $this->assertEquals(block_layout::HALF, $manager->get_block($blockid)->width);
        $manager->set_block_width($blockid, 7);
        $this->assertEquals(block_layout::FULL, $manager->get_block($blockid)->width);

        $manager->set_block_width($blockid, block_layout::THIRD);
        $newcm = duplicate_module($course, get_coursemodule_from_id('learningunit', $unit->cmid));
        $newunit = $DB->get_record('learningunit', ['id' => $newcm->instance]);
        $newmanager = new content_manager($newunit, \context_module::instance($newcm->id));
        $newpages = $newmanager->get_pages();
        $newblocks = $newmanager->get_blocks((int) array_key_first($newpages));
        $this->assertEquals(block_layout::THIRD, reset($newblocks)->width);
    }
}
