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
 * Print view of a worksheet: empty for learners on paper, or with the solution for teachers.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\worksheet;

$id = required_param('id', PARAM_INT);
$blockid = required_param('blockid', PARAM_INT);
$solution = optional_param('solution', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
// Printing is part of preparing lessons; the solution must not reach learners anyway.
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);
$manager = new content_manager($unit, $context);
$block = $manager->get_block($blockid);
if ($block->type !== block_types::WORKSHEET) {
    throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
}
$page = $manager->get_page((int) $block->pageid);

$url = new moodle_url('/mod/learningunit/print.php', ['id' => $cm->id, 'blockid' => $blockid, 'solution' => (int) $solution]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('print');
$title = format_string($unit->name) . ' – ' . format_string($page->title);
$PAGE->set_title($title . ($solution ? ' – ' . get_string('worksheet:solution', 'mod_learningunit') : ''));
$PAGE->set_activity_record($unit);
$PAGE->requires->js_init_code(
    "document.getElementById('mod-learningunit-printbutton').addEventListener('click', function() { window.print(); });"
);

echo $OUTPUT->header();
echo html_writer::start_div('mod-learningunit-print');
echo html_writer::start_div('mod-learningunit-noprint mb-3');
echo html_writer::tag('button', get_string('worksheet:printbutton', 'mod_learningunit'), [
    'type' => 'button',
    'id' => 'mod-learningunit-printbutton',
    'class' => 'btn btn-primary me-2',
]);
echo html_writer::link(
    new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]),
    get_string('back'),
    ['class' => 'btn btn-secondary']
);
echo html_writer::end_div();
echo html_writer::tag('h2', s(format_string($page->title)));
echo html_writer::div(s(format_string($unit->name)) . ($solution ? ' – ' .
    html_writer::tag('strong', get_string('worksheet:solution', 'mod_learningunit')) : ''), 'text-muted mb-3');
if (!$solution) {
    echo html_writer::div(get_string('worksheet:printname', 'mod_learningunit'), 'mod-learningunit-print-name mb-3');
}
echo html_writer::div(
    worksheet::print_html((string) $block->content, $context, (bool) $solution),
    'mod-learningunit-print-sheet'
);
echo html_writer::end_div();
echo $OUTPUT->footer();
