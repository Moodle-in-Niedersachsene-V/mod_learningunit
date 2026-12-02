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

declare(strict_types=1);

namespace mod_learningunit\completion;

use core_completion\activity_custom_completion;
use mod_learningunit\local\navigation;
use mod_learningunit\local\progress;

/**
 * Custom completion rules of the learning unit: all pages viewed, end of the unit reached.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * State of a custom rule for the user.
     *
     * @param string $rule The rule name.
     * @return int COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     */
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $unit = $DB->get_record('learningunit', ['id' => $this->cm->instance], '*', MUST_EXIST);
        if ($rule === 'completionend') {
            $context = \context_module::instance($this->cm->id);
            $canattempt = has_capability('mod/learningunit:attempt', $context, $this->userid);
            $reached = navigation::for_user($unit, $context, $this->userid, false, $canattempt)->has_reached_end();
            return $reached ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
        }
        return (new progress($unit))->has_viewed_all($this->userid) ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * The custom rules of this module.
     *
     * @return string[]
     */
    public static function get_defined_custom_rules(): array {
        return ['completionallpages', 'completionend'];
    }

    /**
     * Descriptions of the custom rules.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        return [
            'completionallpages' => get_string('completiondetail:allpages', 'mod_learningunit'),
            'completionend' => get_string('completiondetail:end', 'mod_learningunit'),
        ];
    }

    /**
     * Order of the rules on the course page.
     *
     * @return string[]
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionallpages', 'completionend'];
    }
}
