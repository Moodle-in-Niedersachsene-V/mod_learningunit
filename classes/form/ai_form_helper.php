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

/**
 * Shared elements of the AI forms.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_form_helper {
    /**
     * Add hidden integer fields.
     *
     * @param \MoodleQuickForm $mform The form.
     * @param string[] $names Field names.
     */
    public static function add_hidden(\MoodleQuickForm $mform, array $names): void {
        foreach ($names as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
    }

    /**
     * Add the request of the teacher.
     *
     * @param \MoodleQuickForm $mform The form.
     * @param string $stringkey Label and help string.
     */
    public static function add_request(\MoodleQuickForm $mform, string $stringkey): void {
        $mform->addElement('textarea', 'request', get_string($stringkey, 'mod_learningunit'), [
            'rows' => 5,
            'cols' => 60,
            'maxlength' => ai_assistant::MAX_REQUEST,
        ]);
        $mform->setType('request', PARAM_TEXT);
        $mform->addRule('request', get_string('required'), 'required', null, 'client');
        $mform->addHelpButton('request', $stringkey, 'mod_learningunit');
    }

    /**
     * Add target group and the option to send the page content.
     *
     * @param \MoodleQuickForm $mform The form.
     */
    public static function add_audience_and_material(\MoodleQuickForm $mform): void {
        $mform->addElement('text', 'audience', get_string('ai:audience', 'mod_learningunit'), ['size' => 40, 'maxlength' => 200]);
        $mform->setType('audience', PARAM_TEXT);
        $mform->addHelpButton('audience', 'ai:audience', 'mod_learningunit');

        $mform->addElement('advcheckbox', 'usepage', get_string('ai:usepage', 'mod_learningunit'));
        $mform->setDefault('usepage', 1);
        $mform->addHelpButton('usepage', 'ai:usepage', 'mod_learningunit');
    }

    /**
     * Errors for an empty or too long request.
     *
     * @param array $data Submitted data.
     * @param string $field Field name.
     * @return array
     */
    public static function validate_request(array $data, string $field = 'request'): array {
        $request = trim((string) ($data[$field] ?? ''));
        if ($request === '') {
            return [$field => get_string('required')];
        }
        if (\core_text::strlen($request) > ai_assistant::MAX_REQUEST) {
            return [$field => get_string('ai:requesttoolong', 'mod_learningunit', ai_assistant::MAX_REQUEST)];
        }
        return [];
    }
}
