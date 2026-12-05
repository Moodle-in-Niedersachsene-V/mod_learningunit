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

namespace mod_learningunit\form;

use mod_learningunit\local\block_layout;
use mod_learningunit\local\block_types;
use mod_learningunit\local\flashcards;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for flashcards: one card per line, front and back separated by a semicolon or a tab.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class flashcards_block_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        foreach (['id', 'pageid', 'blockid'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', block_types::FLASHCARDS);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::FLASHCARDS));
        $mform->addElement('static', 'flashcardsintro', '', get_string('blocktype_flashcards_help', 'mod_learningunit'));
        $mform->addElement('textarea', 'cards', get_string('flashcards:cards', 'mod_learningunit'), [
            'rows' => 15,
            'cols' => 80,
            'class' => 'font-monospace',
        ]);
        $mform->setType('cards', PARAM_RAW);
        $mform->addRule('cards', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('cards', 'flashcards:cards', 'mod_learningunit');

        $mform->addElement('advcheckbox', 'shuffle', get_string('flashcards:shuffle', 'mod_learningunit'));
        $mform->addHelpButton('shuffle', 'flashcards:shuffle', 'mod_learningunit');
        $mform->setDefault('shuffle', 1);

        block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * Check the cards.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $messages = flashcards::parse_list((string) ($data['cards'] ?? ''))['errors'];
        if ($messages) {
            $errors['cards'] = implode('<br>', array_map('s', array_slice($messages, 0, 10)));
        }
        return $errors;
    }
}
