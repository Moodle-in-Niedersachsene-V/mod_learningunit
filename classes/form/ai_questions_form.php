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

use mod_learningunit\local\ai_assistant;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Request for AI questions to a page.
 *
 * Custom data: types (question types available on the site).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_questions_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        ai_form_helper::add_hidden($mform, ['id', 'pageid']);
        $mform->addElement('hidden', 'mode', 'questions');
        $mform->setType('mode', PARAM_ALPHA);

        $mform->addElement('header', 'aiheader', get_string('ai:questionsheading', 'mod_learningunit'));
        ai_form_helper::add_request($mform, 'ai:questionsrequest');

        $counts = array_combine(range(1, ai_assistant::MAX_QUESTIONS), range(1, ai_assistant::MAX_QUESTIONS));
        $mform->addElement('select', 'count', get_string('ai:questioncount', 'mod_learningunit'), $counts);
        $mform->setDefault('count', 3);

        $group = [];
        foreach ($this->_customdata['types'] as $type) {
            $group[] = $mform->createElement('advcheckbox', $type, '', get_string('pluginname', 'qtype_' . $type));
        }
        $mform->addGroup($group, 'qtypes', get_string('ai:questiontypes', 'mod_learningunit'), '<br>');
        foreach (['multichoice', 'truefalse'] as $default) {
            $mform->setDefault('qtypes[' . $default . ']', 1);
        }
        $mform->addHelpButton('qtypes', 'ai:questiontypes', 'mod_learningunit');

        ai_form_helper::add_audience_and_material($mform);

        $this->add_action_buttons(true, get_string('ai:createquestions', 'mod_learningunit'));
    }

    /**
     * At least one question type is needed.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files) + ai_form_helper::validate_request($data);
        if (!array_filter((array) ($data['qtypes'] ?? []))) {
            $errors['qtypes'] = get_string('ai:notypes', 'mod_learningunit');
        }
        return $errors;
    }
}
