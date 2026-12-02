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

/**
 * Settings form of a learning unit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form of a learning unit.
 */
class mod_learningunit_mod_form extends moodleform_mod {
    /**
     * Define the form.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 1333), 'maxlength', 1333, 'client');

        $this->standard_intro_elements();

        $mform->addElement('header', 'navigationheader', get_string('navigationsettings', 'mod_learningunit'));
        $mform->addElement('select', 'navigation', get_string('navigationmode', 'mod_learningunit'), [
            \mod_learningunit\local\navigation::GUIDED => get_string('navigationguided', 'mod_learningunit'),
            \mod_learningunit\local\navigation::FREE => get_string('navigationfree', 'mod_learningunit'),
        ]);
        $mform->setDefault('navigation', \mod_learningunit\local\navigation::GUIDED);
        $mform->addHelpButton('navigation', 'navigationmode', 'mod_learningunit');

        $mform->addElement('header', 'questionsheader', get_string('questionsettings', 'mod_learningunit'));
        $mform->addElement('advcheckbox', 'requireanswered', get_string('requireanswered', 'mod_learningunit'));
        $mform->addHelpButton('requireanswered', 'requireanswered', 'mod_learningunit');
        $mform->hideIf('requireanswered', 'navigation', 'eq', \mod_learningunit\local\navigation::FREE);

        // Grade settings: a plain maximum grade replaces the core grade/scale element,
        // because the grade is calculated from the marks of the questions.
        $this->standard_grading_coursemodule_elements();
        $mform->removeElement('grade');
        $gradeelement = $mform->createElement('text', 'grade', get_string('maximumgrade', 'mod_learningunit'), ['size' => 5]);
        if ($mform->elementExists('gradecat')) {
            $mform->insertElementBefore($gradeelement, 'gradecat');
        } else {
            $mform->addElement($gradeelement);
        }
        $mform->setType('grade', PARAM_INT);
        $mform->setDefault('grade', 100);
        $mform->addHelpButton('grade', 'maximumgrade', 'mod_learningunit');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * The maximum grade must not be negative.
     *
     * @param array $data Form data.
     * @param array $files Files.
     * @return array Errors.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (isset($data['grade']) && (int) $data['grade'] < 0) {
            $errors['grade'] = get_string('error:negativegrade', 'mod_learningunit');
        }
        return $errors;
    }

    /**
     * Custom completion rules: all pages viewed, end of the unit reached.
     *
     * @return string[] Names of the added elements.
     */
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $element = 'completionallpages' . $suffix;
        $mform->addElement('checkbox', $element, '', get_string('completionallpages', 'mod_learningunit'));
        $mform->addHelpButton($element, 'completionallpages', 'mod_learningunit');
        $endelement = 'completionend' . $suffix;
        $mform->addElement('checkbox', $endelement, '', get_string('completionend', 'mod_learningunit'));
        $mform->addHelpButton($endelement, 'completionend', 'mod_learningunit');
        return [$element, $endelement];
    }

    /**
     * Whether a custom completion rule is enabled.
     *
     * @param array $data Form data.
     * @return bool
     */
    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionallpages' . $suffix]) || !empty($data['completionend' . $suffix]);
    }

    /**
     * Keep the rules switched off when their checkbox is not ticked.
     *
     * @param stdClass $data Form data.
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            foreach (['completionallpages', 'completionend'] as $rule) {
                if (empty($data->{$rule . $suffix})) {
                    $data->{$rule . $suffix} = 0;
                }
            }
        }
    }
}
