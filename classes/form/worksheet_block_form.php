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

use mod_learningunit\local\block_layout;
use mod_learningunit\local\block_types;
use mod_learningunit\local\worksheet;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for a worksheet: text with fields in double square brackets.
 *
 * Custom data: editoroptions (array for the editor, without files).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class worksheet_block_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        foreach (['id', 'pageid', 'blockid'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', block_types::WORKSHEET);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::WORKSHEET));
        $mform->addElement('static', 'worksheetsyntax', '', get_string('worksheet:syntax', 'mod_learningunit'));
        $mform->addElement(
            'editor',
            'content_editor',
            get_string('blockcontent', 'mod_learningunit'),
            ['rows' => 15],
            $this->_customdata['editoroptions']
        );
        $mform->setType('content_editor', PARAM_RAW);
        $mform->addRule('content_editor', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('content_editor', 'blocktype_worksheet', 'mod_learningunit');

        $mform->addElement('select', 'mode', get_string('worksheet:mode', 'mod_learningunit'), [
            worksheet::MODE_TYPE => get_string('worksheet:mode_cloze', 'mod_learningunit'),
            worksheet::MODE_WORDBANK => get_string('worksheet:mode_wordbank', 'mod_learningunit'),
        ]);
        $mform->addHelpButton('mode', 'worksheet:mode', 'mod_learningunit');

        $mform->addElement(
            'textarea',
            'distractors',
            get_string('worksheet:distractors', 'mod_learningunit'),
            ['rows' => 3, 'cols' => 50]
        );
        $mform->setType('distractors', PARAM_TEXT);
        $mform->addHelpButton('distractors', 'worksheet:distractors', 'mod_learningunit');
        $mform->hideIf('distractors', 'mode', 'neq', worksheet::MODE_WORDBANK);

        block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * Check the fields of the worksheet.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $mode = ($data['mode'] ?? '') === worksheet::MODE_WORDBANK ? worksheet::MODE_WORDBANK : worksheet::MODE_TYPE;
        $messages = worksheet::validate((string) ($data['content_editor']['text'] ?? ''), $mode);
        if ($messages) {
            $errors['content_editor'] = implode('<br>', array_map('s', $messages));
        }
        return $errors;
    }
}
