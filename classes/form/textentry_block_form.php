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
use mod_learningunit\local\textentry;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a free text block: task, size of the field and an optional limit of characters.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class textentry_block_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        foreach (['id', 'pageid', 'blockid'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', block_types::TEXTENTRY);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::TEXTENTRY));
        $mform->addElement('static', 'textentryintro', '', get_string('blocktype_textentry_help', 'mod_learningunit'));

        $mform->addElement('textarea', 'task', get_string('textentry:task', 'mod_learningunit'), ['rows' => 5, 'cols' => 80]);
        $mform->setType('task', PARAM_NOTAGS);
        $mform->addHelpButton('task', 'textentry:task', 'mod_learningunit');

        $mform->addElement('text', 'placeholder', get_string('textentry:placeholder', 'mod_learningunit'), ['size' => 60]);
        $mform->setType('placeholder', PARAM_TEXT);
        $mform->addHelpButton('placeholder', 'textentry:placeholder', 'mod_learningunit');

        $rows = [];
        foreach ([3, 5, 8, 12, 20] as $count) {
            $rows[$count] = get_string('textentry:rowsoption', 'mod_learningunit', $count);
        }
        $mform->addElement('select', 'rows', get_string('textentry:rows', 'mod_learningunit'), $rows);
        $mform->addHelpButton('rows', 'textentry:rows', 'mod_learningunit');
        $mform->setDefault('rows', textentry::DEFAULT_ROWS);

        $mform->addElement('text', 'maxchars', get_string('textentry:maxchars', 'mod_learningunit'), ['size' => 6]);
        $mform->setType('maxchars', PARAM_INT);
        $mform->addHelpButton('maxchars', 'textentry:maxchars', 'mod_learningunit');
        $mform->setDefault('maxchars', 0);

        block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * Check the limits.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $maxchars = (int) ($data['maxchars'] ?? 0);
        if ($maxchars < 0 || $maxchars > textentry::MAX_CHARS) {
            $errors['maxchars'] = get_string('textentry:maxcharsinvalid', 'mod_learningunit', textentry::MAX_CHARS);
        }
        if (\core_text::strlen((string) ($data['task'] ?? '')) > textentry::MAX_TASK) {
            $errors['task'] = get_string('textentry:tasktoolong', 'mod_learningunit', textentry::MAX_TASK);
        }
        return $errors;
    }

    /**
     * Settings of the block from the submitted data.
     *
     * @param \stdClass $data Form data.
     * @return array
     */
    public static function to_settings(\stdClass $data): array {
        return textentry::clean_settings([
            'task' => (string) ($data->task ?? ''),
            'placeholder' => (string) ($data->placeholder ?? ''),
            'rows' => (int) ($data->rows ?? textentry::DEFAULT_ROWS),
            'maxchars' => (int) ($data->maxchars ?? 0),
        ]);
    }
}
