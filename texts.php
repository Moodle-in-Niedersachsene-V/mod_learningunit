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
 * Texts of the learners in the free text blocks of a learning unit, with feedback of the teacher.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/grouplib.php');

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\textentry;

$id = required_param('id', PARAM_INT);
$blockid = optional_param('blockid', 0, PARAM_INT);
$printmode = optional_param('print', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:reviewtexts', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);
$manager = new content_manager($unit, $context);

// Free text blocks in the order of the unit.
$textblocks = [];
$blockoptions = [];
foreach ($manager->get_pages() as $page) {
    foreach ($manager->get_blocks($page->id) as $block) {
        if ($block->type !== block_types::TEXTENTRY) {
            continue;
        }
        $textblocks[(int) $block->id] = $block;
        $settings = textentry::decode((string) $block->content);
        $label = format_string($page->title, true, ['context' => $context]);
        if ($settings['task'] !== '') {
            $label .= ' – ' . shorten_text($settings['task'], 60);
        }
        $blockoptions[(int) $block->id] = $label;
    }
}
if (!isset($textblocks[$blockid])) {
    $blockid = $textblocks ? (int) array_key_first($textblocks) : 0;
}

$url = new moodle_url('/mod/learningunit/texts.php', ['id' => $cm->id] + ($blockid ? ['blockid' => $blockid] : []));
$PAGE->set_url($url);
if ($printmode) {
    $PAGE->set_pagelayout('print');
}
$PAGE->set_title(format_string($unit->name) . ' – ' . get_string('textentry:overview', 'mod_learningunit'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

// Learners visible to the teacher: separate groups are respected.
$groupmode = groups_get_activity_groupmode($cm);
$groupid = groups_get_activity_group($cm, true);
$learners = [];
$nogroup = $groupmode == SEPARATEGROUPS && !$groupid
    && !has_capability('moodle/site:accessallgroups', $context);
if (!$nogroup) {
    $userfields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
    $learners = get_enrolled_users(
        $context,
        'mod/learningunit:attempt',
        (int) $groupid,
        'u.id, ' . $userfields,
        'u.lastname, u.firstname, u.id',
        0,
        0,
        true
    );
}
$texts = $blockid ? textentry::get_texts($blockid) : [];
// Teachers have the capability to answer too; they are only listed when they wrote something.
$reviewers = get_enrolled_users($context, 'mod/learningunit:reviewtexts', 0, 'u.id');
foreach (array_keys($reviewers) as $reviewerid) {
    if (!isset($texts[(int) $reviewerid])) {
        unset($learners[$reviewerid]);
    }
}

// Feedback of the teacher.
if ($blockid && data_submitted()) {
    require_sesskey();
    $textid = required_param('textid', PARAM_INT);
    // Plain text without tags; it is always printed with s().
    $feedback = required_param('feedback', PARAM_NOTAGS);
    $record = $DB->get_record('learningunit_text', ['id' => $textid, 'blockid' => $blockid,
        'learningunitid' => $unit->id], '*', MUST_EXIST);
    if (!isset($learners[$record->userid])) {
        throw new moodle_exception('nopermissions', 'error', '', get_string('textentry:overview', 'mod_learningunit'));
    }
    textentry::save_feedback($record, $feedback, (int) $USER->id);
    \mod_learningunit\event\text_feedback_saved::create([
        'objectid' => $record->id,
        'context' => $context,
        'relateduserid' => $record->userid,
        'other' => ['blockid' => $blockid],
    ])->trigger();
    $returnurl = new moodle_url($url);
    $returnurl->set_anchor('mod-learningunit-learnertext-' . $record->id);
    redirect(
        $returnurl,
        get_string('textentry:feedbacksaved', 'mod_learningunit'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

if ($printmode) {
    $PAGE->requires->js_init_code(
        "var b = document.getElementById('mod-learningunit-printbutton');" .
        "if (b) { b.addEventListener('click', function() { window.print(); }); }" .
        "window.setTimeout(function() { window.print(); }, 500);"
    );
}

echo $OUTPUT->header();
echo html_writer::start_div('mod-learningunit-texts');
echo $OUTPUT->heading(get_string('textentry:overview', 'mod_learningunit') . ' ' .
    $OUTPUT->help_icon('textentry:overview', 'mod_learningunit'), 2);

if (!$textblocks) {
    echo $OUTPUT->notification(get_string('textentry:noblocks', 'mod_learningunit'), 'info');
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_div('d-flex flex-wrap align-items-center gap-3 mb-3 d-print-none');
if (count($blockoptions) > 1 && !$printmode) {
    echo $OUTPUT->single_select(
        new moodle_url('/mod/learningunit/texts.php', ['id' => $cm->id]),
        'blockid',
        $blockoptions,
        $blockid,
        null,
        null,
        ['label' => get_string('textentry:chooseblock', 'mod_learningunit')]
    );
}
if ($printmode) {
    echo html_writer::tag('button', get_string('worksheet:printbutton', 'mod_learningunit'), [
        'type' => 'button',
        'id' => 'mod-learningunit-printbutton',
        'class' => 'btn btn-primary',
    ]);
    echo html_writer::link($url, get_string('back'), ['class' => 'btn btn-secondary']);
} else {
    groups_print_activity_menu($cm, $url);
    echo html_writer::link(
        new moodle_url($url, ['print' => 1]),
        get_string('textentry:printall', 'mod_learningunit'),
        ['class' => 'btn btn-secondary']
    );
}
echo html_writer::end_div();

$settings = textentry::decode((string) $textblocks[$blockid]->content);
echo html_writer::tag('h3', s($blockoptions[$blockid]), ['class' => 'h5']);
if ($settings['task'] !== '') {
    echo html_writer::div(textentry::text_html($settings['task']), 'mod-learningunit-textentry-task alert alert-light');
}

$written = count(array_intersect_key($texts, $learners));
echo html_writer::div(get_string('textentry:writtencount', 'mod_learningunit', (object) [
    'written' => $written,
    'count' => count($learners),
]), 'text-muted mb-3');

if ($nogroup || !$learners) {
    echo $OUTPUT->notification(get_string('textentry:nolearners', 'mod_learningunit'), 'info');
}

foreach ($learners as $learner) {
    $record = $texts[(int) $learner->id] ?? null;
    $cardid = $record ? 'mod-learningunit-learnertext-' . $record->id : '';
    echo html_writer::start_div('card mb-3 mod-learningunit-learnertext', $cardid ? ['id' => $cardid] : []);
    echo html_writer::start_div('card-body');
    echo html_writer::tag('h4', s(fullname($learner)), ['class' => 'h6 card-title']);
    if (!$record) {
        echo html_writer::div(get_string('textentry:notext', 'mod_learningunit'), 'text-muted');
        echo html_writer::end_div();
        echo html_writer::end_div();
        continue;
    }
    echo html_writer::div(
        get_string('textentry:meta', 'mod_learningunit', (object) [
            'time' => userdate($record->timemodified),
            'words' => textentry::count_words((string) $record->text),
        ]),
        'small text-muted mb-2'
    );
    echo html_writer::div(textentry::text_html((string) $record->text), 'mod-learningunit-learnertext-body mb-3');

    $feedback = (string) $record->feedback;
    if ($feedback !== '') {
        echo html_writer::div(
            html_writer::tag('strong', get_string('textentry:feedback', 'mod_learningunit')) . '<br>' .
                textentry::text_html($feedback),
            'alert alert-info d-none d-print-block'
        );
    }
    $fieldid = 'mod-learningunit-feedback-' . $record->id;
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => $url->out(false),
        'class' => 'd-print-none',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'textid', 'value' => $record->id]);
    echo html_writer::label(get_string('textentry:feedback', 'mod_learningunit'), $fieldid, false, ['class' => 'form-label']);
    echo html_writer::tag('textarea', s($feedback), [
        'id' => $fieldid,
        'name' => 'feedback',
        'rows' => 3,
        'maxlength' => textentry::MAX_TASK,
        'class' => 'form-control mb-2',
    ]);
    $status = $record->timefeedback ? get_string('textentry:feedbackat', 'mod_learningunit', userdate($record->timefeedback)) : '';
    echo html_writer::div(
        html_writer::tag('button', get_string('textentry:savefeedback', 'mod_learningunit'), [
            'type' => 'submit',
            'class' => 'btn btn-primary btn-sm',
        ]) . html_writer::span($status, 'small text-muted'),
        'd-flex flex-wrap align-items-center gap-2'
    );
    echo html_writer::end_tag('form');
    echo html_writer::end_div();
    echo html_writer::end_div();
}

echo html_writer::end_div();
echo $OUTPUT->footer();
