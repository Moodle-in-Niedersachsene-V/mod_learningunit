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
 * Form of an image block: picture, alternative text, caption and source.
 *
 * The file picker offers all repositories of the site, for example upload,
 * the image pool or Wikimedia Commons. Custom data: fileoptions.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class image_block_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'pageid');
        $mform->setType('pageid', PARAM_INT);
        $mform->addElement('hidden', 'blockid');
        $mform->setType('blockid', PARAM_INT);
        $mform->addElement('hidden', 'type', block_types::IMAGE);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::IMAGE));
        $mform->addElement(
            'filemanager',
            'imagefile',
            get_string('imagefile', 'mod_learningunit'),
            null,
            $this->_customdata['fileoptions']
        );
        $mform->addRule('imagefile', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('imagefile', 'imagefile', 'mod_learningunit');

        $mform->addElement('advcheckbox', 'decorative', get_string('decorative', 'mod_learningunit'));
        $mform->addHelpButton('decorative', 'decorative', 'mod_learningunit');

        $mform->addElement('text', 'alt', get_string('alttext', 'mod_learningunit'), ['size' => 60, 'maxlength' => 255]);
        $mform->setType('alt', PARAM_TEXT);
        $mform->addHelpButton('alt', 'alttext', 'mod_learningunit');
        $mform->hideIf('alt', 'decorative', 'checked');

        $mform->addElement('text', 'caption', get_string('caption', 'mod_learningunit'), ['size' => 60, 'maxlength' => 255]);
        $mform->setType('caption', PARAM_TEXT);
        $mform->addHelpButton('caption', 'caption', 'mod_learningunit');

        $mform->addElement(
            'text',
            'attribution',
            get_string('attribution', 'mod_learningunit'),
            ['size' => 60, 'maxlength' => 255]
        );
        $mform->setType('attribution', PARAM_TEXT);
        $mform->addHelpButton('attribution', 'attribution', 'mod_learningunit');

        \mod_learningunit\local\block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * Alternative text is required unless the picture is decorative.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (empty($data['decorative']) && trim((string) ($data['alt'] ?? '')) === '') {
            $errors['alt'] = get_string('error:altrequired', 'mod_learningunit');
        }
        return $errors;
    }
}
