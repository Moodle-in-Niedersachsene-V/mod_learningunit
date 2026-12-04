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
 * Review of AI questions: the teacher chooses which ones are imported.
 *
 * Custom data: previews (HTML of each question, already escaped), hasstack (whether STACK questions are included).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_review_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        ai_form_helper::add_hidden($mform, ['id', 'pageid', 'review']);
        $mform->addElement('hidden', 'mode', 'questions');
        $mform->setType('mode', PARAM_ALPHA);

        $mform->addElement('header', 'aiheader', get_string('ai:reviewheading', 'mod_learningunit'));
        $mform->addElement('static', 'reviewinfo', '', get_string('ai:reviewinfo', 'mod_learningunit'));
        foreach ($this->_customdata['previews'] as $index => $preview) {
            $label = get_string('ai:takequestion', 'mod_learningunit', $index + 1);
            $mform->addElement('advcheckbox', 'take[' . $index . ']', $label);
            $mform->setDefault('take[' . $index . ']', 1);
            $mform->addElement('static', 'preview' . $index, '', $preview);
        }

        if (!empty($this->_customdata['hasstack'])) {
            $mform->addElement('advcheckbox', 'keepbroken', get_string('ai:keepbroken', 'mod_learningunit'));
            $mform->addHelpButton('keepbroken', 'ai:keepbroken', 'mod_learningunit');
        }

        $this->add_action_buttons(true, get_string('ai:importselected', 'mod_learningunit'));
    }
}
