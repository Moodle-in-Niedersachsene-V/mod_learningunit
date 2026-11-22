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
 * Test data generator for mod_learningunit.
 *
 * @package    mod_learningunit
 * @category   test
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;

/**
 * Test data generator for mod_learningunit.
 */
class mod_learningunit_generator extends testing_module_generator {
    /**
     * Create a learning unit.
     *
     * @param array|stdClass|null $record Instance data.
     * @param array|null $options Course module options.
     * @return stdClass The instance record with cmid.
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;
        if (!isset($record->completionallpages)) {
            $record->completionallpages = 0;
        }
        return parent::create_instance($record, (array) $options);
    }

    /**
     * Create a page with text blocks.
     *
     * @param stdClass $unit The instance record returned by create_instance().
     * @param string $title The page title.
     * @param string[] $texts Contents of text blocks to add.
     * @return int The page id.
     */
    public function create_page(stdClass $unit, string $title, array $texts = []): int {
        $manager = new content_manager($unit, context_module::instance($unit->cmid));
        $pageid = $manager->add_page($title);
        foreach ($texts as $text) {
            $blockid = $manager->add_block($pageid, block_types::TEXT);
            $manager->update_block($blockid, $text, FORMAT_HTML);
        }
        return $pageid;
    }
}
