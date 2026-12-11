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
 * AI support for authors: text drafts, questions and pictures.
 *
 * All requests go through the placement aiplacement_aiauthoring. Results are
 * drafts: text is put into the block editor, questions are shown for review,
 * pictures are put into the image block form. Nothing is saved before the
 * teacher saves.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\form\ai_image_form;
use mod_learningunit\form\ai_questions_form;
use mod_learningunit\form\ai_review_form;
use mod_learningunit\form\ai_text_form;
use mod_learningunit\local\ai_assistant;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\flashcards;
use mod_learningunit\local\worksheet;

$id = required_param('id', PARAM_INT);
$mode = required_param('mode', PARAM_ALPHA);
$pageid = required_param('pageid', PARAM_INT);
$blockid = optional_param('blockid', 0, PARAM_INT);
$type = optional_param('type', block_types::TEXT, PARAM_ALPHA);
$review = optional_param('review', 0, PARAM_BOOL);
$preview = optional_param('preview', 0, PARAM_BOOL);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);
$manager = new content_manager($unit, $context);

if (!in_array($mode, ['text', 'questions', 'image', 'svg'], true)) {
    throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
}
$manager->get_page($pageid);
$block = null;
if ($blockid) {
    $block = $manager->get_block($blockid);
    if ((int) $block->pageid !== $pageid) {
        throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
    }
    $type = $block->type;
}
$aitypes = [block_types::WORKSHEET, block_types::FLASHCARDS, block_types::GRAPH];
if ($mode === 'text' && !block_types::is_text($type) && !in_array($type, $aitypes, true)) {
    throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
}
if ($mode === 'image' || $mode === 'svg') {
    $type = block_types::IMAGE;
    if ($block && $block->type !== block_types::IMAGE) {
        throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
    }
}

$params = ['id' => $cm->id, 'mode' => $mode, 'pageid' => $pageid];
if ($mode !== 'questions') {
    $params += ['blockid' => $blockid, 'type' => $type];
}
$url = new moodle_url('/mod/learningunit/ai.php', $params);
$blockurl = new moodle_url('/mod/learningunit/editblock.php', ['id' => $cm->id, 'blockid' => $blockid, 'pageid' => $pageid,
    'type' => $type]);
$editurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$returnurl = $mode === 'questions' ? $editurl : $blockurl;

$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

$isimage = $mode === 'image';
$unavailable = ai_assistant::unavailable_message($context, $isimage);
if ($unavailable !== null) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification($unavailable, 'warning');
    echo $OUTPUT->single_button($returnurl, get_string('back'), 'get');
    echo $OUTPUT->footer();
    exit;
}

// The AI usage policy of the site must be accepted once before the first request.
if (!ai_assistant::has_accepted_policy()) {
    if ($action === 'acceptpolicy' && confirm_sesskey()) {
        ai_assistant::accept_policy($context);
        redirect($url);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('aiusagepolicy', 'core_ai'));
    echo $OUTPUT->box(get_string('userpolicy', 'core_ai'), 'generalbox');
    echo html_writer::start_div('d-flex gap-2');
    echo $OUTPUT->render(new single_button(
        new moodle_url($url, ['action' => 'acceptpolicy']),
        get_string('acceptai', 'core_ai'),
        'post',
        single_button::BUTTON_PRIMARY
    ));
    echo $OUTPUT->single_button($returnurl, get_string('cancel'), 'get');
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

/**
 * Print a page with a form and an optional error.
 *
 * @param moodleform $form The form.
 * @param string $error Error message, already escaped.
 */
function mod_learningunit_ai_page(moodleform $form, string $error = ''): void {
    global $OUTPUT;
    echo $OUTPUT->header();
    if ($error !== '') {
        echo $OUTPUT->notification($error, 'error');
    }
    echo $OUTPUT->notification(get_string('ai:privacynote', 'mod_learningunit'), 'info', false);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($mode === 'text' && $type === block_types::GRAPH) {
    $form = new ai_text_form($url, ['type' => $type]);
    $form->set_data(['id' => $cm->id, 'pageid' => $pageid, 'blockid' => $blockid]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    $error = '';
    if ($data = $form->get_data()) {
        try {
            $prompt = ai_assistant::build_graph_prompt(
                ai_assistant::clean_request($data->request),
                (string) $data->audience,
                !empty($data->usepage) ? ai_assistant::page_material($manager, $pageid, $blockid) : '',
            );
            $settings = ai_assistant::parse_graph(ai_assistant::generate_text($context, $prompt));
            if ($settings === null) {
                throw new moodle_exception('ai:invalidgraph', 'mod_learningunit');
            }
            ai_assistant::store_draft($cm->id, 'text', [
                'settings' => $settings,
                'pageid' => $pageid,
                'blockid' => $blockid,
                'type' => $type,
            ]);
            redirect(new moodle_url($blockurl, ['aidraft' => 1]));
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
        }
    }
    mod_learningunit_ai_page($form, $error);
}

if ($mode === 'text' && $type === block_types::FLASHCARDS) {
    $existingcards = flashcards::decode($block ? (string) $block->content : '')['cards'];
    $form = new ai_text_form($url, ['type' => $type, 'hasexisting' => !empty($existingcards)]);
    $form->set_data(['id' => $cm->id, 'pageid' => $pageid, 'blockid' => $blockid]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    $error = '';
    if ($data = $form->get_data()) {
        try {
            $keep = !empty($data->keep) ? $existingcards : [];
            $prompt = ai_assistant::build_flashcards_prompt(
                ai_assistant::clean_request($data->request),
                (int) $data->count,
                (string) $data->audience,
                !empty($data->usepage) ? ai_assistant::page_material($manager, $pageid, $blockid) : '',
                array_column($keep, 'front'),
            );
            $cards = ai_assistant::parse_flashcards(ai_assistant::generate_text($context, $prompt));
            if (!$cards) {
                throw new moodle_exception('ai:invalidflashcards', 'mod_learningunit');
            }
            $cards = array_slice(array_merge($keep, $cards), 0, flashcards::MAX_CARDS);
            ai_assistant::store_draft($cm->id, 'text', [
                'html' => flashcards::format_list($cards),
                'pageid' => $pageid,
                'blockid' => $blockid,
                'type' => $type,
            ]);
            redirect(new moodle_url($blockurl, ['aidraft' => 1]));
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
        }
    }
    mod_learningunit_ai_page($form, $error);
}

if ($mode === 'text') {
    $isworksheet = $type === block_types::WORKSHEET;
    $sheet = $isworksheet ? worksheet::decode($block ? (string) $block->content : '') : null;
    if ($isworksheet) {
        $existing = trim(strip_tags((string) $sheet['html'])) !== '' ? (string) $sheet['html'] : '';
    } else {
        $existing = $block ? ai_assistant::html_to_plain((string) $block->content) : '';
    }
    $form = new ai_text_form($url, [
        'type' => $type,
        'hasexisting' => $existing !== '',
        'wordbank' => $isworksheet && $sheet['mode'] === worksheet::MODE_WORDBANK,
    ]);
    $form->set_data(['id' => $cm->id, 'pageid' => $pageid, 'blockid' => $blockid]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    $error = '';
    if ($data = $form->get_data()) {
        try {
            $request = ai_assistant::clean_request($data->request);
            $material = !empty($data->usepage) ? ai_assistant::page_material($manager, $pageid, $blockid) : '';
            if ($isworksheet) {
                $prompt = ai_assistant::build_worksheet_prompt(
                    $request,
                    (string) ($data->length ?? 'medium'),
                    (string) $data->audience,
                    $material,
                    !empty($data->revise) ? $existing : '',
                    !empty($data->simplefields),
                );
            } else {
                $prompt = ai_assistant::build_text_prompt(
                    $request,
                    $type,
                    (string) ($data->length ?? 'medium'),
                    (string) $data->audience,
                    $material,
                    !empty($data->revise) ? $existing : '',
                );
            }
            $html = ai_assistant::clean_generated_html(ai_assistant::generate_text($context, $prompt));
            if ($html === '') {
                throw new moodle_exception('ai:invalidtext', 'mod_learningunit');
            }
            $draft = ['pageid' => $pageid, 'blockid' => $blockid, 'type' => $type];
            if ($isworksheet) {
                [$html, $draft['distractors']] = ai_assistant::split_worksheet($html);
                $fieldmode = !empty($data->simplefields) ? worksheet::MODE_WORDBANK : worksheet::MODE_TYPE;
                $draft['mode'] = $fieldmode;
                $messages = worksheet::validate($html, $fieldmode);
                if ($messages) {
                    throw new moodle_exception('ai:invalidworksheet', 'mod_learningunit', '', s(implode(' ', $messages)));
                }
            }
            ai_assistant::store_draft($cm->id, 'text', ['html' => $html] + $draft);
            redirect(new moodle_url($blockurl, ['aidraft' => 1]));
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
        }
    }
    mod_learningunit_ai_page($form, $error);
}

if ($mode === 'questions') {
    $draft = ai_assistant::get_draft($cm->id, 'questions');
    if ($review && $draft && (int) $draft['pageid'] === $pageid) {
        $previews = array_map([ai_assistant::class, 'question_preview'], $draft['questions']);
        $hasstack = in_array('stack', array_column($draft['questions'], 'type'), true);
        $form = new ai_review_form(new moodle_url($url, ['review' => 1]), ['previews' => $previews, 'hasstack' => $hasstack]);
        $form->set_data(['id' => $cm->id, 'pageid' => $pageid, 'review' => 1]);
        if ($form->is_cancelled()) {
            ai_assistant::clear_draft($cm->id, 'questions');
            redirect($editurl);
        }
        $error = '';
        if ($data = $form->get_data()) {
            $selected = [];
            foreach ($draft['questions'] as $index => $question) {
                if (!empty($data->take[$index])) {
                    $selected[] = $question;
                }
            }
            if (!$selected) {
                redirect($editurl);
            }
            try {
                $broken = 0;
                $failed = [];
                $added = ai_assistant::import_questions(
                    $manager,
                    $context,
                    $course,
                    $pageid,
                    $selected,
                    $broken,
                    $failed,
                    !empty($data->keepbroken)
                );
                ai_assistant::clear_draft($cm->id, 'questions');
                if ($broken) {
                    \core\notification::warning(get_string('ai:stackbroken', 'mod_learningunit', $broken));
                }
                foreach ($failed as $name => $reason) {
                    $a = (object) ['name' => s($name), 'reason' => nl2br(s($reason))];
                    \core\notification::error(get_string('ai:questionfailed', 'mod_learningunit', $a));
                }
                redirect(
                    $editurl,
                    get_string('ai:questionsadded', 'mod_learningunit', $added),
                    null,
                    \core\output\notification::NOTIFY_SUCCESS
                );
            } catch (moodle_exception $e) {
                $error = $e->getMessage();
            }
        }
        mod_learningunit_ai_page($form, $error);
    }

    $types = ai_assistant::available_question_types();
    $form = new ai_questions_form($url, ['types' => $types]);
    $form->set_data(['id' => $cm->id, 'pageid' => $pageid]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    $error = '';
    if ($data = $form->get_data()) {
        $chosen = array_values(array_intersect($types, array_keys(array_filter((array) $data->qtypes))));
        try {
            $prompt = ai_assistant::build_questions_prompt(
                ai_assistant::clean_request($data->request),
                (int) $data->count,
                $chosen,
                (string) $data->audience,
                !empty($data->usepage) ? ai_assistant::page_material($manager, $pageid) : '',
            );
            $questions = ai_assistant::parse_questions(ai_assistant::generate_text($context, $prompt), $chosen);
            ai_assistant::store_draft($cm->id, 'questions', ['questions' => $questions, 'pageid' => $pageid]);
            redirect(new moodle_url($url, ['review' => 1]));
        } catch (moodle_exception $e) {
            $error = $e->getMessage();
        }
    }
    mod_learningunit_ai_page($form, $error);
}

// Modes image (picture of an image model) and svg (graphic drawn as SVG by a text model).
$issvg = $mode === 'svg';
$draft = ai_assistant::get_draft($cm->id, 'image');
$draftmatches = $draft && (int) $draft['pageid'] === $pageid && (int) $draft['blockid'] === $blockid;
$draftfile = $draftmatches ? ai_assistant::get_draft_image($draft) : null;

$form = new ai_image_form($url, ['svg' => $issvg]);
$form->set_data([
    'id' => $cm->id,
    'pageid' => $pageid,
    'blockid' => $blockid,
    'request' => $draftmatches ? $draft['description'] : '',
    'aspectratio' => $draftmatches ? $draft['aspectratio'] : 'landscape',
]);
if ($form->is_cancelled()) {
    ai_assistant::clear_draft($cm->id, 'image');
    redirect($returnurl);
}
$error = '';
if ($data = $form->get_data()) {
    try {
        $request = ai_assistant::clean_request($data->request);
        if ($issvg) {
            $material = !empty($data->usepage) ? ai_assistant::page_material($manager, $pageid) : '';
            $file = ai_assistant::generate_svg($context, $request, $data->aspectratio, $material);
        } else {
            $file = ai_assistant::generate_image($context, $request, $data->aspectratio);
        }
        ai_assistant::store_draft($cm->id, 'image', [
            'pageid' => $pageid,
            'blockid' => $blockid,
            'itemid' => (int) $file->get_itemid(),
            'filepath' => $file->get_filepath(),
            'filename' => $file->get_filename(),
            'contenthash' => $file->get_contenthash(),
            'description' => trim($data->request),
            'aspectratio' => $data->aspectratio,
        ]);
        redirect(new moodle_url($url, ['preview' => 1]));
    } catch (moodle_exception $e) {
        $error = $e->getMessage();
    }
}

if ($preview && $draftfile && $error === '') {
    $imageurl = moodle_url::make_draftfile_url(
        $draftfile->get_itemid(),
        $draftfile->get_filepath(),
        $draftfile->get_filename()
    );
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('ai:imagepreview', 'mod_learningunit'));
    echo html_writer::tag('figure', html_writer::empty_tag('img', [
        'src' => $imageurl->out(false),
        'alt' => $draft['description'],
        'class' => 'img-fluid rounded border',
    ]) . html_writer::tag('figcaption', s($draft['description']), ['class' => 'figure-caption']), ['class' => 'figure']);
    echo $OUTPUT->notification(get_string('ai:imagelicenceinfo', 'mod_learningunit'), 'info', false);
    echo html_writer::start_div('d-flex flex-wrap gap-2 mb-4');
    echo $OUTPUT->render(new single_button(
        new moodle_url($blockurl, ['aiimage' => 1]),
        get_string('ai:useimage', 'mod_learningunit'),
        'get',
        single_button::BUTTON_PRIMARY
    ));
    echo $OUTPUT->single_button($returnurl, get_string('cancel'), 'get');
    echo html_writer::end_div();
    echo $OUTPUT->heading(get_string('ai:newimage', 'mod_learningunit'), 3);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}
mod_learningunit_ai_page($form, $error);
