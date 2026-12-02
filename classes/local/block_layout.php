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

/**
 * Width of a block on the page, in columns of a twelve column grid.
 *
 * Blocks follow each other in rows: a half and a half block share one row, the next
 * block starts a new row when the row is full. On small screens every block uses the full width.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class block_layout {
    /** @var int Full width. */
    public const FULL = 12;

    /** @var int Two thirds. */
    public const TWOTHIRDS = 8;

    /** @var int Half. */
    public const HALF = 6;

    /** @var int One third. */
    public const THIRD = 4;

    /** @var array<int, string> Width => language string key. */
    private const NAMES = [
        self::FULL => 'widthfull',
        self::TWOTHIRDS => 'widthtwothirds',
        self::HALF => 'widthhalf',
        self::THIRD => 'widththird',
    ];

    /**
     * Valid widths.
     *
     * @return int[]
     */
    public static function widths(): array {
        return array_keys(self::NAMES);
    }

    /**
     * A valid width; anything unknown becomes the full width.
     *
     * @param mixed $width The width.
     * @return int
     */
    public static function clean($width): int {
        $width = (int) $width;
        return isset(self::NAMES[$width]) ? $width : self::FULL;
    }

    /**
     * Name of a width.
     *
     * @param int $width The width.
     * @return string
     */
    public static function get_name(int $width): string {
        return get_string(self::NAMES[self::clean($width)], 'mod_learningunit');
    }

    /**
     * Add the width select with help to a block form.
     *
     * @param \MoodleQuickForm $mform The form.
     */
    public static function add_form_element(\MoodleQuickForm $mform): void {
        $options = [];
        foreach (self::widths() as $width) {
            $options[$width] = self::get_name($width);
        }
        $mform->addElement('select', 'width', get_string('blockwidth', 'mod_learningunit'), $options);
        $mform->setType('width', PARAM_INT);
        $mform->setDefault('width', self::FULL);
        $mform->addHelpButton('width', 'blockwidth', 'mod_learningunit');
    }
}
