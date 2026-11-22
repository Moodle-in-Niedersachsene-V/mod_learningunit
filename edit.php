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

/**
 * Editor of a learning unit: overview, moving and deleting pages and blocks.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\local\content_manager;
use mod_learningunit\output\edit_overview;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$itemid = optional_param('itemid', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$url = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name) . ': ' . get_string('editunit', 'mod_learningunit'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$manager = new content_manager($unit, $context);

$moves = ['pageup' => -1, 'pagedown' => 1, 'blockup' => -1, 'blockdown' => 1];
if (isset($moves[$action])) {
    require_sesskey();
    if (str_starts_with($action, 'page')) {
        $manager->move_page($itemid, $moves[$action]);
    } else {
        $manager->move_block($itemid, $moves[$action]);
    }
    redirect($url);
}

if ($action === 'deletepage' || $action === 'deleteblock') {
    if ($confirm) {
        require_sesskey();
        if ($action === 'deletepage') {
            $manager->delete_page($itemid);
        } else {
            $manager->delete_block($itemid);
        }
        redirect($url, get_string('deleted', 'mod_learningunit'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'deletepage') {
        $page = $manager->get_page($itemid);
        $message = get_string('confirmdeletepage', 'mod_learningunit', format_string($page->title));
    } else {
        $manager->get_block($itemid);
        $message = get_string('confirmdeleteblock', 'mod_learningunit');
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        $message,
        new moodle_url($url, ['action' => $action, 'itemid' => $itemid, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->render(new edit_overview($cm, $manager));
echo $OUTPUT->footer();
