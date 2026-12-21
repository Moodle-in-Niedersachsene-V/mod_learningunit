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
 * Text, note, image, video, question, worksheet, flashcards and graph.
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

    /** @var string One picture with alternative text, caption and licence. */
    public const IMAGE = 'image';

    /** @var string A video link, embedded by the media filters or the PeerTube repository. */
    public const VIDEO = 'video';

    /** @var string A question from the question bank of the unit. */
    public const QUESTION = 'question';

    /** @var string Worksheet: text with fields that are checked like a Cloze question. */
    public const WORKSHEET = 'worksheet';

    /** @var string Flashcards with front and back that learners turn over. */
    public const FLASHCARDS = 'flashcards';

    /** @var string Interactive graph drawn with JSXGraph. */
    public const GRAPH = 'graph';

    /** @var string Free text field: learners write a text that the teacher can read and comment on. */
    public const TEXTENTRY = 'textentry';

    /**
     * All block types available in this version.
     *
     * @return string[]
     */
    public static function all(): array {
        return [self::TEXT, self::NOTE, self::IMAGE, self::VIDEO, self::QUESTION, self::WORKSHEET, self::FLASHCARDS, self::GRAPH,
            self::TEXTENTRY];
    }

    /**
     * Whether the block type holds rich text edited with the text editor.
     *
     * @param string $type The type.
     * @return bool
     */
    public static function is_text(string $type): bool {
        return $type === self::TEXT || $type === self::NOTE;
    }

    /**
     * Whether the block type stores its settings as JSON (image, video).
     *
     * @param string $type The type.
     * @return bool
     */
    public static function is_media(string $type): bool {
        return $type === self::IMAGE || $type === self::VIDEO;
    }

    /**
     * Whether blocks of the type are linked to a question (question and worksheet).
     *
     * @param string $type The type.
     * @return bool
     */
    public static function has_question(string $type): bool {
        return $type === self::QUESTION || $type === self::WORKSHEET;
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
