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

namespace mod_learningunit\local;

/**
 * Tracks which pages of a learning unit a user has viewed.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class progress {
    /**
     * Create a progress tracker.
     *
     * @param \stdClass $learningunit The learningunit record.
     */
    public function __construct(
        /** @var \stdClass The learningunit record. */
        private readonly \stdClass $learningunit,
    ) {
    }

    /**
     * Record that a user has viewed a page. Viewing a page again keeps the first time.
     *
     * @param int $userid The user id.
     * @param int $pageid The page id; must belong to this unit.
     * @return bool True if this was the first view of the page.
     */
    public function record_view(int $userid, int $pageid): bool {
        global $DB;
        if (!$DB->record_exists('learningunit_page', ['id' => $pageid, 'learningunitid' => $this->learningunit->id])) {
            throw new \moodle_exception('error:pagenotfound', 'mod_learningunit');
        }
        if ($DB->record_exists('learningunit_progress', ['pageid' => $pageid, 'userid' => $userid])) {
            return false;
        }
        $DB->insert_record('learningunit_progress', (object) [
            'learningunitid' => $this->learningunit->id,
            'pageid' => $pageid,
            'userid' => $userid,
            'timeviewed' => time(),
        ]);
        return true;
    }

    /**
     * Get the ids of the pages a user has viewed.
     *
     * @param int $userid The user id.
     * @return int[]
     */
    public function get_viewed_pageids(int $userid): array {
        global $DB;
        $pageids = $DB->get_fieldset_select(
            'learningunit_progress',
            'pageid',
            'learningunitid = :learningunitid AND userid = :userid',
            ['learningunitid' => $this->learningunit->id, 'userid' => $userid]
        );
        return array_map('intval', $pageids);
    }

    /**
     * Whether a user has viewed every page. A unit without pages is never complete.
     *
     * @param int $userid The user id.
     * @return bool
     */
    public function has_viewed_all(int $userid): bool {
        global $DB;
        $pageids = array_map('intval', $DB->get_fieldset_select(
            'learningunit_page',
            'id',
            'learningunitid = :learningunitid',
            ['learningunitid' => $this->learningunit->id]
        ));
        if (!$pageids) {
            return false;
        }
        return !array_diff($pageids, $this->get_viewed_pageids($userid));
    }
}
