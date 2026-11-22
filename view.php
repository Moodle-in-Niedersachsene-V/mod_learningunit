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
 * Learner view of a learning unit, one page at a time.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\local\content_manager;
use mod_learningunit\local\progress;
use mod_learningunit\output\view_page;

$id = required_param('id', PARAM_INT);
$pageid = optional_param('pageid', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:view', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$PAGE->set_url('/mod/learningunit/view.php', ['id' => $cm->id] + ($pageid ? ['pageid' => $pageid] : []));
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$manager = new content_manager($unit, $context);
$pages = $manager->get_pages();
$canmanage = has_capability('mod/learningunit:manage', $context);

if (!$pageid) {
    $event = \mod_learningunit\event\course_module_viewed::create([
        'objectid' => $unit->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('learningunit', $unit);
    $event->trigger();
    (new completion_info($course))->set_module_viewed($cm);
}

if (!$pages) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('nopagesyet', 'mod_learningunit'), 'info');
    if ($canmanage) {
        echo $OUTPUT->single_button(
            new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]),
            get_string('editunit', 'mod_learningunit'),
            'get'
        );
    }
    echo $OUTPUT->footer();
    exit;
}

$page = $pageid ? $manager->get_page($pageid) : reset($pages);

$progress = new progress($unit);
if (!isguestuser() && $progress->record_view($USER->id, $page->id)) {
    $completion = new completion_info($course);
    if ($completion->is_enabled($cm) && $unit->completionallpages) {
        $completion->update_state($cm, COMPLETION_UNKNOWN, $USER->id);
    }
}

$renderable = new view_page(
    $cm,
    $pages,
    $page,
    $manager->get_blocks($page->id),
    $progress->get_viewed_pageids($USER->id),
    $canmanage
);

echo $OUTPUT->header();
echo $OUTPUT->render($renderable);
echo $OUTPUT->footer();
