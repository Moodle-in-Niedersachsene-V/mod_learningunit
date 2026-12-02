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

use mod_learningunit\local\block_types;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to choose the question of a question block.
 *
 * Custom data: questions (entry id => name), questionbankurl (moodle_url).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_block_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $questions = $this->_customdata['questions'];
        $questionbankurl = $this->_customdata['questionbankurl'];

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'pageid');
        $mform->setType('pageid', PARAM_INT);
        $mform->addElement('hidden', 'blockid');
        $mform->setType('blockid', PARAM_INT);
        $mform->addElement('hidden', 'type', block_types::QUESTION);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::QUESTION));
        $mform->addElement(
            'static',
            'questionbanklink',
            '',
            \html_writer::link($questionbankurl, get_string('openquestionbank', 'mod_learningunit'), ['target' => '_blank'])
        );

        $mform->addElement('select', 'questionentry', get_string('question', 'mod_learningunit'), $questions);
        $mform->setType('questionentry', PARAM_INT);
        $mform->addRule('questionentry', null, 'required', null, 'client');
        $mform->addHelpButton('questionentry', 'blocktype_question', 'mod_learningunit');

        \mod_learningunit\local\block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * The chosen question must be one of the offered questions.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_key_exists((int) ($data['questionentry'] ?? 0), $this->_customdata['questions'])) {
            $errors['questionentry'] = get_string('error:questionnotavailable', 'mod_learningunit');
        }
        return $errors;
    }
}
