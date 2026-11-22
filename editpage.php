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
 * Add a page or rename a page of a learning unit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\form\page_form;
use mod_learningunit\local\content_manager;

$id = required_param('id', PARAM_INT);
$pageid = optional_param('pageid', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$manager = new content_manager($unit, $context);
$page = $pageid ? $manager->get_page($pageid) : null;

$url = new moodle_url('/mod/learningunit/editpage.php', ['id' => $cm->id, 'pageid' => $pageid]);
$returnurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$form = new page_form($url);
$form->set_data(['id' => $cm->id, 'pageid' => $pageid, 'title' => $page->title ?? '']);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $title = trim($data->title);
    if ($page) {
        $manager->update_page($page->id, $title);
    } else {
        $manager->add_page($title);
    }
    redirect($returnurl);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($page ? 'renamepage' : 'addpage', 'mod_learningunit'), 3);
$form->display();
echo $OUTPUT->footer();
