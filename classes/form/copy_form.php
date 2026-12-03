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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Choose the question bank of the course into which the questions are copied.
 *
 * Custom data: banks (course module id => name, 0 for a shared bank that is still created),
 * count (number of questions), name (name of the new category).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class copy_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('static', 'copyinfo', '', get_string('copyquestionsinfo', 'mod_learningunit', [
            'count' => $this->_customdata['count'],
            'name' => $this->_customdata['name'],
        ]));

        $mform->addElement('select', 'bankcmid', get_string('targetbank', 'mod_learningunit'), $this->_customdata['banks']);
        $mform->setType('bankcmid', PARAM_INT);
        $mform->addHelpButton('bankcmid', 'targetbank', 'mod_learningunit');

        $this->add_action_buttons(true, get_string('copyquestions', 'mod_learningunit'));
    }

    /**
     * Only offered banks can be chosen.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!array_key_exists((int) ($data['bankcmid'] ?? -1), $this->_customdata['banks'])) {
            $errors['bankcmid'] = get_string('error:invalidbank', 'mod_learningunit');
        }
        return $errors;
    }
}
