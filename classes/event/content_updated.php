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
 * A page or block of a learning unit was created, changed, moved or deleted.
 *
 * other['action'] names the change (pagecreated, pageupdated, pagedeleted,
 * blockcreated, blockupdated, blockdeleted), other['itemid'] the page or block.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_updated extends \core\event\base {
    /**
     * Init method.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'learningunit';
    }

    /**
     * Localised event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventcontentupdated', 'mod_learningunit');
    }

    /**
     * Non-localised description.
     *
     * @return string
     */
    public function get_description(): string {
        $action = clean_param($this->other['action'] ?? '', PARAM_ALPHA);
        $itemid = (int) ($this->other['itemid'] ?? 0);
        return "The user with id '{$this->userid}' made the change '{$action}' (item id '{$itemid}') " .
            "in the learning unit with course module id '{$this->contextinstanceid}'.";
    }

    /**
     * Link to the editor.
     *
     * @return \moodle_url
     */
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/learningunit/edit.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Check the data.
     */
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['action'])) {
            throw new \coding_exception('The \'action\' value must be set in other.');
        }
        if (!isset($this->other['itemid'])) {
            throw new \coding_exception('The \'itemid\' value must be set in other.');
        }
    }

    /**
     * Mapping for backup and restore.
     *
     * @return array
     */
    public static function get_objectid_mapping(): array {
        return ['db' => 'learningunit', 'restore' => 'learningunit'];
    }

    /**
     * Mapping of the other fields for backup and restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
