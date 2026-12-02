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
 * Set the rule of a page: where learners go depending on their result.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\form\rule_form;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\navigation;
use mod_learningunit\local\page_rules;

$id = required_param('id', PARAM_INT);
$pageid = required_param('pageid', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$manager = new content_manager($unit, $context);
$page = $manager->get_page($pageid);
$pages = $manager->get_pages();

$url = new moodle_url('/mod/learningunit/editrule.php', ['id' => $cm->id, 'pageid' => $page->id]);
$returnurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

// Source pages: this page and earlier pages that contain questions.
$pageswithquestions = [];
foreach ($manager->get_all_question_blocks() as $block) {
    $pageswithquestions[(int) $block->pageid] = true;
}
$sources = [];
$number = 0;
foreach ($pages as $candidate) {
    $number++;
    if (isset($pageswithquestions[(int) $candidate->id])) {
        $sources[(int) $candidate->id] = get_string('pagenumber', 'mod_learningunit', $number) . ': '
            . format_string($candidate->title, true, ['context' => $context]);
    }
    if ((int) $candidate->id === (int) $page->id) {
        break;
    }
}

$heading = get_string('editrule', 'mod_learningunit') . ': ' . format_string($page->title, true, ['context' => $context]);

if (!$sources) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading($heading, 3);
    echo $OUTPUT->notification(get_string('rulenoquestions', 'mod_learningunit'), 'info');
    echo $OUTPUT->single_button($returnurl, get_string('back'), 'get');
    echo $OUTPUT->footer();
    exit;
}

$form = new rule_form($url, [
    'sources' => $sources,
    'targets' => page_rules::target_options($pages, (int) $page->id, $context),
]);
$hasrule = page_rules::has_rule($page);
$form->set_data([
    'id' => $cm->id,
    'pageid' => $page->id,
    'userule' => $hasrule ? 1 : 0,
    'rulesource' => $hasrule ? (int) $page->rulesource : (int) array_key_last($sources),
    'rulethreshold' => $hasrule ? (int) $page->rulethreshold : 80,
    'rulepass' => (int) $page->rulepass,
    'rulefail' => (int) $page->rulefail,
]);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    if (empty($data->userule)) {
        $manager->set_page_rule($page->id, 0, 0, page_rules::NEXT, page_rules::NEXT);
    } else {
        $manager->set_page_rule(
            $page->id,
            (int) $data->rulesource,
            (int) $data->rulethreshold,
            (int) $data->rulepass,
            (int) $data->rulefail
        );
    }
    redirect($returnurl);
}

echo $OUTPUT->header();
echo $OUTPUT->heading($heading, 3);
if ((int) $unit->navigation === navigation::FREE) {
    echo $OUTPUT->notification(get_string('rulesfreenavigation', 'mod_learningunit'), 'warning');
}
$form->display();
echo $OUTPUT->footer();
