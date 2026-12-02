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
use mod_learningunit\local\media_block;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form of a video block: link, title and caption.
 *
 * The link can be chosen with the file picker (for example from the PeerTube
 * repository) or pasted.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class video_block_form extends \moodleform {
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
        $mform->addElement('hidden', 'type', block_types::VIDEO);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::VIDEO));
        $mform->addElement(
            'url',
            'videourl',
            get_string('videourl', 'mod_learningunit'),
            ['size' => 60],
            ['usefilepicker' => true]
        );
        $mform->setType('videourl', PARAM_URL);
        $mform->addRule('videourl', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('videourl', 'videourl', 'mod_learningunit');

        $mform->addElement('text', 'videotitle', get_string('videotitle', 'mod_learningunit'), ['size' => 60, 'maxlength' => 255]);
        $mform->setType('videotitle', PARAM_TEXT);
        $mform->addRule('videotitle', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('videotitle', 'videotitle', 'mod_learningunit');

        $mform->addElement('text', 'caption', get_string('caption', 'mod_learningunit'), ['size' => 60, 'maxlength' => 255]);
        $mform->setType('caption', PARAM_TEXT);
        $mform->addHelpButton('caption', 'caption', 'mod_learningunit');

        \mod_learningunit\local\block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * Only absolute http and https links are accepted.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!media_block::is_allowed_url((string) ($data['videourl'] ?? ''))) {
            $errors['videourl'] = get_string('error:invalidvideourl', 'mod_learningunit');
        }
        if (trim((string) ($data['videotitle'] ?? '')) === '') {
            $errors['videotitle'] = get_string('required');
        }
        return $errors;
    }
}
