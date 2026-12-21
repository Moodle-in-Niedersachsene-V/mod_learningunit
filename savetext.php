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
 * Saves the text of a learner in a free text block.
 *
 * Called by the form of the block; with ajax=1 the answer is JSON for the script of the block.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\navigation;
use mod_learningunit\local\textentry;

$id = required_param('id', PARAM_INT);
$blockid = required_param('blockid', PARAM_INT);
// Plain text without tags; it is always printed with s().
$text = required_param('text', PARAM_NOTAGS);
$ajax = optional_param('ajax', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
require_sesskey();
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:attempt', $context);
if (isguestuser()) {
    throw new require_login_exception('Guests cannot save texts.');
}
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

// The content manager only returns blocks of this unit.
$manager = new content_manager($unit, $context);
$block = $manager->get_block($blockid);
if ($block->type !== block_types::TEXTENTRY) {
    throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
}
// Texts can only be written on pages the learner may open.
$canmanage = has_capability('mod/learningunit:manage', $context);
$navigation = navigation::for_user($unit, $context, $USER->id, $canmanage, true);
if (!$navigation->is_reachable((int) $block->pageid)) {
    throw new moodle_exception('pagenotreachable', 'mod_learningunit');
}

$record = textentry::save_text($block, (int) $unit->id, (int) $USER->id, $text);
if ($record) {
    \mod_learningunit\event\text_saved::create([
        'objectid' => $record->id,
        'context' => $context,
        'other' => ['blockid' => (int) $block->id],
    ])->trigger();
}

if ($ajax) {
    $time = $record ? (int) $record->timemodified : time();
    @header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'saved' => true,
        'message' => get_string('textentry:savedat', 'mod_learningunit', userdate($time)),
    ]);
    die();
}

$returnurl = new moodle_url('/mod/learningunit/view.php', ['id' => $cm->id, 'pageid' => $block->pageid]);
$returnurl->set_anchor(textentry::field_id((int) $block->id));
redirect($returnurl, get_string('textentry:savednow', 'mod_learningunit'), null, \core\output\notification::NOTIFY_SUCCESS);
