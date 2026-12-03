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
 * Export a learning unit as SCORM 1.2 package.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/questionlib.php');

use mod_learningunit\local\content_manager;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\scorm_export;

$id = required_param('id', PARAM_INT);
$download = optional_param('download', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$url = new moodle_url('/mod/learningunit/scorm.php', ['id' => $cm->id]);
$returnurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$export = new scorm_export($unit, $context, $course);
if ($download) {
    require_sesskey();
    $zipfile = $export->export();
    send_temp_file($zipfile, $export->filename());
}

// Question types that the package cannot show.
$references = new question_blocks($context);
$unsupported = [];
foreach ((new content_manager($unit, $context))->get_all_question_blocks() as $block) {
    $questionid = $references->get_questionid((int) $block->id);
    $qtype = $questionid ? (string) $DB->get_field('question', 'qtype', ['id' => $questionid]) : '';
    if ($qtype !== '' && !in_array($qtype, scorm_export::SUPPORTED_QTYPES, true)) {
        $unsupported[$qtype] = question_bank::get_qtype_name($qtype);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('scormexport', 'mod_learningunit'), 3);
echo html_writer::tag('p', get_string('scormexportinfo', 'mod_learningunit'));
if ($unsupported) {
    echo $OUTPUT->notification(
        get_string('scormunsupportedlist', 'mod_learningunit', implode(', ', $unsupported)),
        'warning'
    );
}
echo html_writer::div(
    $OUTPUT->single_button(
        new moodle_url($url, ['download' => 1, 'sesskey' => sesskey()]),
        get_string('scormdownload', 'mod_learningunit'),
        'post',
        ['type' => 'primary']
    ) . $OUTPUT->single_button($returnurl, get_string('back'), 'get'),
    'd-flex gap-2'
);
echo $OUTPUT->footer();
