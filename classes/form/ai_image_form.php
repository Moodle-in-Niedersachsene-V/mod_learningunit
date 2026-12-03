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
 * Request for an AI picture in an image block.
 *
 * Custom data: svg (true for a graphic drawn as SVG by a text model).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_image_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        ai_form_helper::add_hidden($mform, ['id', 'pageid', 'blockid']);
        $svg = !empty($this->_customdata['svg']);
        $mform->addElement('hidden', 'mode', $svg ? 'svg' : 'image');
        $mform->setType('mode', PARAM_ALPHA);

        $mform->addElement('header', 'aiheader', get_string($svg ? 'ai:svgheading' : 'ai:imageheading', 'mod_learningunit'));
        ai_form_helper::add_request($mform, $svg ? 'ai:svgrequest' : 'ai:imagerequest');

        $ratios = [];
        foreach (['landscape', 'square', 'portrait'] as $ratio) {
            $ratios[$ratio] = get_string('ai:ratio_' . $ratio, 'mod_learningunit');
        }
        $mform->addElement('select', 'aspectratio', get_string('ai:aspectratio', 'mod_learningunit'), $ratios);
        $mform->setDefault('aspectratio', 'landscape');

        if ($svg) {
            $mform->addElement('advcheckbox', 'usepage', get_string('ai:usepage', 'mod_learningunit'));
            $mform->setDefault('usepage', 1);
            $mform->addHelpButton('usepage', 'ai:usepage', 'mod_learningunit');
        }

        $mform->addElement('static', 'imagelicence', '', get_string('ai:imagelicenceinfo', 'mod_learningunit'));

        $this->add_action_buttons(true, get_string($svg ? 'ai:createsvg' : 'ai:createimage', 'mod_learningunit'));
    }

    /**
     * Check the length of the description.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        return parent::validation($data, $files) + ai_form_helper::validate_request($data);
    }
}
