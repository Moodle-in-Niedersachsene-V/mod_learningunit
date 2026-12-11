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
use mod_learningunit\local\block_types;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Request for an AI draft of a text or note block.
 *
 * Custom data: type (text or note), hasexisting (whether the block has text to revise).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_text_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $type = $this->_customdata['type'];

        ai_form_helper::add_hidden($mform, ['id', 'pageid', 'blockid']);
        $mform->addElement('hidden', 'type', $type);
        $mform->setType('type', PARAM_ALPHA);
        $mform->addElement('hidden', 'mode', 'text');
        $mform->setType('mode', PARAM_ALPHA);

        $mform->addElement('header', 'aiheader', get_string('ai:textheading', 'mod_learningunit', block_types::get_name($type)));
        $isworksheet = $type === block_types::WORKSHEET;
        if ($type === block_types::GRAPH) {
            ai_form_helper::add_request($mform, 'ai:graphrequest');
            ai_form_helper::add_audience_and_material($mform);
            $this->add_action_buttons(true, get_string('ai:createdraft', 'mod_learningunit'));
            return;
        }
        if ($type === block_types::FLASHCARDS) {
            ai_form_helper::add_request($mform, 'ai:flashcardsrequest');
            $counts = [];
            foreach ([5, 10, 15, 20, 30] as $count) {
                $counts[$count] = $count;
            }
            $mform->addElement('select', 'count', get_string('ai:flashcardscount', 'mod_learningunit'), $counts);
            $mform->setDefault('count', 10);
            if (!empty($this->_customdata['hasexisting'])) {
                $mform->addElement('advcheckbox', 'keep', get_string('ai:flashcardskeep', 'mod_learningunit'));
                $mform->addHelpButton('keep', 'ai:flashcardskeep', 'mod_learningunit');
                $mform->setDefault('keep', 1);
            }
            ai_form_helper::add_audience_and_material($mform);
            $this->add_action_buttons(true, get_string('ai:createdraft', 'mod_learningunit'));
            return;
        }
        ai_form_helper::add_request($mform, $isworksheet ? 'ai:worksheetrequest' : 'ai:textrequest');

        if (!empty($this->_customdata['hasexisting'])) {
            $revise = $isworksheet ? 'ai:worksheetrevise' : 'ai:revise';
            $mform->addElement('advcheckbox', 'revise', get_string($revise, 'mod_learningunit'));
            $mform->addHelpButton('revise', $revise, 'mod_learningunit');
            if ($isworksheet) {
                $mform->setDefault('revise', 1);
            }
        }
        if ($isworksheet) {
            $mform->addElement('advcheckbox', 'simplefields', get_string('ai:worksheetsimple', 'mod_learningunit'));
            $mform->addHelpButton('simplefields', 'ai:worksheetsimple', 'mod_learningunit');
            $mform->setDefault('simplefields', !empty($this->_customdata['wordbank']));
        }
        if ($type === block_types::TEXT || $isworksheet) {
            $lengths = [];
            foreach (ai_assistant::LENGTHS as $length) {
                $lengths[$length] = get_string('ai:length_' . $length, 'mod_learningunit');
            }
            $mform->addElement('select', 'length', get_string('ai:length', 'mod_learningunit'), $lengths);
            $mform->setDefault('length', 'medium');
        }
        ai_form_helper::add_audience_and_material($mform);

        $this->add_action_buttons(true, get_string('ai:createdraft', 'mod_learningunit'));
    }

    /**
     * Check the length of the request.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        return parent::validation($data, $files) + ai_form_helper::validate_request($data);
    }
}
