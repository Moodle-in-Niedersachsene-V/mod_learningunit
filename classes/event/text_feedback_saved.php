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

namespace mod_learningunit\event;

/**
 * A teacher saved feedback on the text of a learner.
 *
 * objectid is the id in learningunit_text, other['blockid'] the free text block.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text_feedback_saved extends \core\event\base {
    /**
     * Init method.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'learningunit_text';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventtextfeedbacksaved', 'mod_learningunit');
    }

    /**
     * Non-localised description.
     *
     * @return string
     */
    public function get_description(): string {
        $blockid = (int) ($this->other['blockid'] ?? 0);
        return "The user with id '{$this->userid}' saved feedback on the text of the user with id '{$this->relateduserid}' " .
            "in the free text block with id '{$blockid}' of the learning unit with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * Link to the place of the text.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/learningunit/texts.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Check the data.
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['blockid'])) {
            throw new \coding_exception('The \'blockid\' value must be set in other.');
        }
        if (empty($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set.');
        }
    }

    /**
     * Mapping of the object id for restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'learningunit_text', 'restore' => 'learningunit_text'];
    }

    /**
     * Mapping of other for restore.
     *
     * @return array
     */
    public static function get_other_mapping(): array {
        return ['blockid' => ['db' => 'learningunit_block', 'restore' => 'learningunit_block']];
    }
}
