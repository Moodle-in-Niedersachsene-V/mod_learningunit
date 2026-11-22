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
 * Options of the text editor for block content.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class editor_options {
    /**
     * Editor options for a module context.
     *
     * @param \context_module $context The module context.
     * @return array
     */
    public static function for_context(\context_module $context): array {
        global $CFG;
        // The constant EDITOR_UNLIMITED_FILES is defined in formslib.php, which is
        // not loaded yet when the options are prepared before the form is built.
        require_once($CFG->libdir . '/formslib.php');
        return [
            'subdirs' => false,
            'maxfiles' => \EDITOR_UNLIMITED_FILES,
            'maxbytes' => $CFG->maxbytes,
            'trusttext' => false,
            'noclean' => false,
            'context' => $context,
        ];
    }
}
