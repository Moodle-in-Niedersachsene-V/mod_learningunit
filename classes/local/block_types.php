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
 * The block types a page can contain.
 *
 * Build 1a offers text and note. Image, video and question follow in later builds.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class block_types {
    /** @var string Rich text. */
    public const TEXT = 'text';

    /** @var string Highlighted note box ("Merke"). */
    public const NOTE = 'note';

    /**
     * All block types available in this version.
     *
     * @return string[]
     */
    public static function all(): array {
        return [self::TEXT, self::NOTE];
    }

    /**
     * Whether a block type exists.
     *
     * @param string $type The type.
     * @return bool
     */
    public static function is_valid(string $type): bool {
        return in_array($type, self::all(), true);
    }

    /**
     * Human readable name of a block type.
     *
     * @param string $type The type.
     * @return string
     */
    public static function get_name(string $type): string {
        return get_string('blocktype_' . $type, 'mod_learningunit');
    }
}
