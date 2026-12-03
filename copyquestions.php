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
 * Copy the questions of a learning unit into a question bank of the course.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\form\copy_form;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\question_transfer;

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$url = new moodle_url('/mod/learningunit/copyquestions.php', ['id' => $cm->id]);
$returnurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$count = count((new question_blocks($context))->get_latest_questions());
$banks = question_transfer::get_target_banks($course);
$hassystembank = (bool) \core_question\local\bank\question_bank_helper::get_default_open_instance_system_type($course);
if (!$hassystembank && has_capability('moodle/question:add', context_course::instance($course->id))) {
    // The shared bank of the course does not exist yet: it is created when it is chosen.
    $banks = [0 => get_string('newcoursebank', 'mod_learningunit')] + $banks;
}

$form = null;
if ($count && $banks) {
    $form = new copy_form($url, [
        'banks' => $banks,
        'count' => $count,
        'name' => format_string($unit->name, true, ['context' => $context]),
    ]);
    $form->set_data(['id' => $cm->id, 'bankcmid' => array_key_first($banks)]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $result = question_transfer::copy_to_course_bank($unit, $context, $course, (int) $data->bankcmid);
        $bankurl = new moodle_url('/question/edit.php', ['cmid' => $result['bankcmid']]);
        redirect(
            $returnurl,
            get_string('copyquestionsdone', 'mod_learningunit', ['count' => $result['count'], 'url' => $bankurl->out(false)]),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('copyquestions', 'mod_learningunit'), 3);
if (!$count) {
    echo $OUTPUT->notification(get_string('noquestionsinbank', 'mod_learningunit'), 'info');
    echo $OUTPUT->single_button($returnurl, get_string('back'), 'get');
} else if (!$form) {
    echo $OUTPUT->notification(get_string('notargetbank', 'mod_learningunit'), 'info');
    echo $OUTPUT->single_button($returnurl, get_string('back'), 'get');
} else {
    $form->display();
}
echo $OUTPUT->footer();
