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
 * Form for the rule of a page: which questions decide and where learners go.
 *
 * Custom data: sources (page id => name, this page and earlier pages with questions),
 * targets (target => name, see page_rules::target_options()).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $sources = $this->_customdata['sources'];
        $targets = $this->_customdata['targets'];

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'pageid');
        $mform->setType('pageid', PARAM_INT);

        $mform->addElement('advcheckbox', 'userule', get_string('userule', 'mod_learningunit'));
        $mform->addHelpButton('userule', 'userule', 'mod_learningunit');

        $mform->addElement('select', 'rulesource', get_string('rulesource', 'mod_learningunit'), $sources);
        $mform->setType('rulesource', PARAM_INT);
        $mform->addHelpButton('rulesource', 'rulesource', 'mod_learningunit');
        $mform->hideIf('rulesource', 'userule', 'notchecked');

        $mform->addElement('text', 'rulethreshold', get_string('rulethreshold', 'mod_learningunit'), ['size' => 4]);
        $mform->setType('rulethreshold', PARAM_INT);
        $mform->setDefault('rulethreshold', 80);
        $mform->addHelpButton('rulethreshold', 'rulethreshold', 'mod_learningunit');
        $mform->hideIf('rulethreshold', 'userule', 'notchecked');

        $mform->addElement('select', 'rulepass', get_string('rulepass', 'mod_learningunit'), $targets);
        $mform->setType('rulepass', PARAM_INT);
        $mform->addHelpButton('rulepass', 'rulepass', 'mod_learningunit');
        $mform->hideIf('rulepass', 'userule', 'notchecked');

        $mform->addElement('select', 'rulefail', get_string('rulefail', 'mod_learningunit'), $targets);
        $mform->setType('rulefail', PARAM_INT);
        $mform->addHelpButton('rulefail', 'rulefail', 'mod_learningunit');
        $mform->hideIf('rulefail', 'userule', 'notchecked');

        $this->add_action_buttons();
    }

    /**
     * Threshold between 0 and 100; source and targets from the offered lists.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['userule'])) {
            return $errors;
        }
        $threshold = (int) ($data['rulethreshold'] ?? -1);
        if ($threshold < 0 || $threshold > 100) {
            $errors['rulethreshold'] = get_string('error:rulethreshold', 'mod_learningunit');
        }
        if (!array_key_exists((int) ($data['rulesource'] ?? 0), $this->_customdata['sources'])) {
            $errors['rulesource'] = get_string('required');
        }
        foreach (['rulepass', 'rulefail'] as $field) {
            if (!array_key_exists((int) ($data[$field] ?? 0), $this->_customdata['targets'])) {
                $errors[$field] = get_string('error:ruletarget', 'mod_learningunit');
            }
        }
        return $errors;
    }
}
