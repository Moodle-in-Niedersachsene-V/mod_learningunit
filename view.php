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

use mod_learningunit\local\attempt_manager;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\navigation;
use mod_learningunit\local\progress;
use mod_learningunit\output\view_page;

$id = required_param('id', PARAM_INT);
$pageid = optional_param('pageid', 0, PARAM_INT);
// Print view of the page with the own entries; the browser can save it as PDF.
$printmode = optional_param('print', 0, PARAM_BOOL);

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

if (!$pageid && !data_submitted()) {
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
$PAGE->set_url('/mod/learningunit/view.php', ['id' => $cm->id, 'pageid' => $page->id]);
if ($printmode) {
    $PAGE->set_pagelayout('print');
}

$canattempt = !isguestuser() && has_capability('mod/learningunit:attempt', $context);
$progress = new progress($unit);
// Guided navigation: pages ahead of the learner stay closed.
$navigation = navigation::for_user($unit, $context, $USER->id, $canmanage, $canattempt);
if (!$navigation->is_reachable((int) $page->id)) {
    redirect(
        new moodle_url('/mod/learningunit/view.php', ['id' => $cm->id, 'pageid' => $navigation->get_fallback_pageid()]),
        get_string('pagenotreachable', 'mod_learningunit'),
        null,
        \core\output\notification::NOTIFY_INFO
    );
}

// Questions of this page: one attempt per user, answers are checked right away.
$questionblocks = $manager->get_question_blocks($page->id);
$questionhtml = [];
$slots = [];
$nextlocked = false;
if ($questionblocks && $canattempt) {
    $attemptmanager = new attempt_manager($unit, $context);
    $attempt = $attemptmanager->get_or_create_attempt($USER->id);
    $quba = $attemptmanager->load_usage($attempt);
    $slots = $attemptmanager->ensure_slots($attempt, $quba, $questionblocks);

    if ($slots && data_submitted()) {
        require_sesskey();
        $attemptmanager->process($attempt, $quba);
        // Answers can decide a page rule and so lead to the end of the unit.
        $completion = new completion_info($course);
        if ($completion->is_enabled($cm) && $unit->completionend) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $USER->id);
        }
        redirect($PAGE->url);
    }

    $numbers = array_flip(array_map('intval', array_keys($manager->get_all_question_blocks())));
    $options = $attemptmanager->get_display_options();
    foreach ($slots as $blockid => $slot) {
        $quba->render_question_head_html($slot);
        $questionhtml[$blockid] = \mod_learningunit\local\field_feedback::decorate(
            $quba->render_question($slot, $options, ($numbers[$blockid] ?? 0) + 1),
            $quba->get_question_attempt($slot)
        );
    }
    question_engine::initialise_js();
    $nextlocked = !$navigation->is_free() && !empty($unit->requireanswered)
        && !$attemptmanager->are_finished($quba, array_values($slots));
}

$isnewview = !isguestuser() && $progress->record_view($USER->id, $page->id);
$completion = new completion_info($course);
if ($isnewview && $completion->is_enabled($cm) && ($unit->completionallpages || $unit->completionend)) {
    $completion->update_state($cm, COMPLETION_UNKNOWN, $USER->id);
}

// Table of contents after this view and the answers have been saved.
$navigation = navigation::for_user($unit, $context, $USER->id, $canmanage, $canattempt);

$pageblocks = $manager->get_blocks($page->id);
if (in_array(block_types::FLASHCARDS, array_column($pageblocks, 'type'), true)) {
    $PAGE->requires->js(new moodle_url('/mod/learningunit/scorm/flashcards.js'));
}
if (in_array(block_types::GRAPH, array_column($pageblocks, 'type'), true)) {
    $PAGE->requires->js(new moodle_url('/mod/learningunit/scorm/graph.js'));
}
$texts = [];
foreach ($pageblocks as $pageblock) {
    if ($pageblock->type === block_types::TEXTENTRY && $canattempt) {
        $texts[(int) $pageblock->id] = \mod_learningunit\local\textentry::get_text((int) $pageblock->id, (int) $USER->id);
    }
}
if ($texts) {
    $PAGE->requires->js(new moodle_url('/mod/learningunit/js/textentry.js'));
}
if ($printmode) {
    // Graphs and formulas are drawn first; then the print dialogue opens.
    $PAGE->requires->js_init_code(
        "var p = function() { window.print(); };" .
        "document.querySelectorAll('.mod-learningunit-printnow').forEach(function(b) { b.addEventListener('click', p); });" .
        "window.setTimeout(p, 800);"
    );
}
$renderable = new view_page(
    $cm,
    $pages,
    $page,
    $pageblocks,
    $progress->get_viewed_pageids($USER->id),
    $canmanage,
    $questionhtml,
    array_values($slots),
    $canattempt,
    $nextlocked,
    $navigation,
    array_filter($texts),
    (bool) $printmode
);

echo $OUTPUT->header();
echo $OUTPUT->render($renderable);
echo $OUTPUT->footer();
