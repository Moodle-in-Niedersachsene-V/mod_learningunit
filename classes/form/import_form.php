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
 * Upload form for a .lu.zip package.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('filepicker', 'package', get_string('packagefile', 'mod_learningunit'), null, [
            'accepted_types' => ['.zip'],
            'maxbytes' => $this->_customdata['maxbytes'],
        ]);
        $mform->addRule('package', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('package', 'packagefile', 'mod_learningunit');

        $mform->addElement('advcheckbox', 'applysettings', get_string('applysettings', 'mod_learningunit'));
        $mform->addHelpButton('applysettings', 'applysettings', 'mod_learningunit');

        $this->add_action_buttons(true, get_string('importpackage', 'mod_learningunit'));
    }
}
