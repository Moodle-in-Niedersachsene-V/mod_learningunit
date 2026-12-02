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
 * Import a .lu.zip package into a learning unit: the pages are added at the end.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\form\import_form;
use mod_learningunit\local\package;

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$url = new moodle_url('/mod/learningunit/import.php', ['id' => $cm->id]);
$returnurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$form = new import_form($url, ['maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes, $course->maxbytes)]);
$form->set_data(['id' => $cm->id]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $dir = make_request_directory();
    $zipfile = $dir . '/upload.zip';
    if (!$form->save_file('package', $zipfile, true)) {
        throw new moodle_exception('error:packageinvalid', 'mod_learningunit');
    }
    $counts = package::import($zipfile, $unit, $context, $course, !empty($data->applysettings));
    redirect(
        $returnurl,
        get_string('importdone', 'mod_learningunit', $counts),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('importpackage', 'mod_learningunit'), 3);
echo $OUTPUT->notification(get_string('importinfo', 'mod_learningunit'), 'info');
$form->display();
echo $OUTPUT->footer();
