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
 * Add or edit a block of a learning unit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_learningunit\form\block_form;
use mod_learningunit\form\flashcards_block_form;
use mod_learningunit\form\textentry_block_form;
use mod_learningunit\form\graph_block_form;
use mod_learningunit\form\image_block_form;
use mod_learningunit\form\question_block_form;
use mod_learningunit\form\video_block_form;
use mod_learningunit\form\worksheet_block_form;
use mod_learningunit\local\ai_assistant;
use mod_learningunit\local\block_layout;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\editor_options;
use mod_learningunit\local\flashcards;
use mod_learningunit\local\graph;
use mod_learningunit\local\media_block;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\textentry;
use mod_learningunit\local\worksheet;

$id = required_param('id', PARAM_INT);
$blockid = optional_param('blockid', 0, PARAM_INT);
$pageid = optional_param('pageid', 0, PARAM_INT);
$type = optional_param('type', block_types::TEXT, PARAM_ALPHA);
// Set when the teacher comes back from ai.php with a draft text or picture.
$aidraft = optional_param('aidraft', 0, PARAM_BOOL);
$aiimage = optional_param('aiimage', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'learningunit');
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/learningunit:manage', $context);
$unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);

$manager = new content_manager($unit, $context);
if ($blockid) {
    $block = $manager->get_block($blockid);
    $pageid = (int) $block->pageid;
    $type = $block->type;
} else {
    $block = null;
    $manager->get_page($pageid);
    if (!block_types::is_valid($type)) {
        throw new moodle_exception('error:invalidblocktype', 'mod_learningunit');
    }
}

$url = new moodle_url('/mod/learningunit/editblock.php', ['id' => $cm->id, 'blockid' => $blockid, 'pageid' => $pageid,
    'type' => $type]);
$returnurl = new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($unit->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($unit);

/**
 * Button to the AI support for this block, with help icon; empty if AI is not available.
 *
 * @param string $mode text, image or svg.
 * @param bool $available Whether the AI action is available.
 * @param array $params Parameters of ai.php.
 * @return string HTML
 */
function mod_learningunit_ai_button(string $mode, bool $available, array $params): string {
    global $OUTPUT;
    if (!$available) {
        return '';
    }
    $keys = ['text' => 'ai:draftbutton', 'image' => 'ai:createimagebutton', 'svg' => 'ai:createsvgbutton'];
    $key = $keys[$mode];
    $button = $OUTPUT->single_button(
        new moodle_url('/mod/learningunit/ai.php', ['mode' => $mode] + $params),
        get_string($key, 'mod_learningunit'),
        'get'
    );
    return html_writer::div($button . ' ' . $OUTPUT->help_icon($key, 'mod_learningunit'), 'd-flex align-items-center gap-2 mb-3');
}

$aiparams = ['id' => $cm->id, 'pageid' => $pageid, 'blockid' => $blockid, 'type' => $type];

if ($type === block_types::QUESTION) {
    $questionblocks = new question_blocks($context);
    $questions = $questionblocks->get_available_questions();
    $questionbankurl = new moodle_url('/question/edit.php', ['cmid' => $cm->id]);

    if (!$questions) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification(get_string('noquestionsinbank', 'mod_learningunit'), 'info');
        echo $OUTPUT->single_button($questionbankurl, get_string('openquestionbank', 'mod_learningunit'), 'get');
        echo $OUTPUT->single_button($returnurl, get_string('back'), 'get');
        echo $OUTPUT->footer();
        exit;
    }

    $form = new question_block_form($url, ['questions' => $questions, 'questionbankurl' => $questionbankurl]);
    $form->set_data([
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'questionentry' => $blockid ? $questionblocks->get_entryid($blockid) : null,
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::QUESTION);
        $manager->set_block_question($savedid, (int) $data->questionentry);
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($type === block_types::WORKSHEET) {
    // Worksheets have no files: the text becomes a question, whose files would live elsewhere.
    $editoroptions = ['maxfiles' => 0, 'noclean' => false, 'context' => $context, 'subdirs' => false];
    $sheet = worksheet::decode((string) ($block->content ?? ''));
    // A text created on ai.php is put into the editor; it is saved with the form.
    $textdraft = $aidraft ? ai_assistant::get_draft($cm->id, 'text') : null;
    $draftinserted = $textdraft && (int) $textdraft['pageid'] === $pageid && (int) $textdraft['blockid'] === $blockid
        && $textdraft['type'] === $type;
    if ($draftinserted) {
        $sheet['html'] = $textdraft['html'];
        // The AI draft says whether the fields are for the word bank and brings wrong words for it.
        if (($textdraft['mode'] ?? '') === worksheet::MODE_WORDBANK) {
            $sheet['mode'] = worksheet::MODE_WORDBANK;
            $sheet['distractors'] = ($textdraft['distractors'] ?? []) ?: $sheet['distractors'];
        } else if (($textdraft['mode'] ?? '') === worksheet::MODE_TYPE) {
            $sheet['mode'] = worksheet::MODE_TYPE;
        }
        ai_assistant::clear_draft($cm->id, 'text');
    }
    $form = new worksheet_block_form($url, ['editoroptions' => $editoroptions]);
    $form->set_data([
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'content_editor' => ['text' => $sheet['html'], 'format' => FORMAT_HTML],
        'mode' => $sheet['mode'],
        'distractors' => implode("\n", $sheet['distractors']),
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $newsheet = [
            'html' => clean_text((string) $data->content_editor['text'], FORMAT_HTML),
            'mode' => (string) $data->mode,
            'distractors' => worksheet::clean_distractors((string) ($data->distractors ?? '')),
        ];
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::WORKSHEET);
        $page = $manager->get_page($pageid);
        $name = get_string('blocktype_worksheet', 'mod_learningunit') . ': ' . format_string($page->title);
        try {
            worksheet::save($manager, $context, $course, $savedid, $newsheet, $name);
        } catch (moodle_exception $e) {
            if (!$blockid) {
                $manager->delete_block($savedid);
            }
            throw $e;
        }
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    if ($draftinserted) {
        echo $OUTPUT->notification(get_string('ai:draftinserted', 'mod_learningunit'), 'info');
    }
    echo mod_learningunit_ai_button('text', ai_assistant::text_available($context), $aiparams);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($type === block_types::GRAPH) {
    $settings = $block ? graph::decode((string) $block->content) : graph::defaults();
    // Settings suggested on ai.php are put into the form; they are saved with the form.
    $graphdraft = $aidraft ? ai_assistant::get_draft($cm->id, 'text') : null;
    $draftinserted = $graphdraft && (int) $graphdraft['pageid'] === $pageid && (int) $graphdraft['blockid'] === $blockid
        && $graphdraft['type'] === $type && is_array($graphdraft['settings'] ?? null);
    if ($draftinserted) {
        $settings = graph::decode((string) json_encode($graphdraft['settings']));
        ai_assistant::clear_draft($cm->id, 'text');
    }
    $form = new graph_block_form($url);
    $form->set_data([
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'template' => $settings['template'],
        'caption' => $settings['caption'],
        'term' => $settings['term'],
        'compare' => $settings['compare'],
        'sliders' => graph::format_sliders($settings['sliders']),
        'points' => graph::format_points($settings['points']),
        'draggable' => (int) $settings['draggable'],
        'grid' => (int) $settings['grid'],
        'task' => $settings['task'],
        'targetpoints' => graph::format_points($settings['targetpoints']),
        'targetterm' => $settings['targetterm'],
        'feedbackright' => $settings['feedbackright'],
        'feedbackwrong' => $settings['feedbackwrong'],
        'xmin' => graph::number($settings['xmin']),
        'xmax' => graph::number($settings['xmax']),
        'ymin' => graph::number($settings['ymin']),
        'ymax' => graph::number($settings['ymax']),
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        [$newsettings] = graph_block_form::to_settings($data);
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::GRAPH);
        $manager->update_block($savedid, graph::encode($newsettings), FORMAT_PLAIN);
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    if ($draftinserted) {
        echo $OUTPUT->notification(get_string('graph:draftinserted', 'mod_learningunit'), 'info');
    }
    echo mod_learningunit_ai_button('text', ai_assistant::text_available($context), $aiparams);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($type === block_types::TEXTENTRY) {
    $settings = textentry::decode((string) ($block->content ?? ''));
    $form = new textentry_block_form($url);
    $form->set_data([
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'task' => $settings['task'],
        'placeholder' => $settings['placeholder'],
        'rows' => $settings['rows'],
        'maxchars' => $settings['maxchars'],
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::TEXTENTRY);
        $manager->update_block($savedid, textentry::encode(textentry_block_form::to_settings($data)), FORMAT_PLAIN);
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($type === block_types::FLASHCARDS) {
    $deck = flashcards::decode((string) ($block->content ?? ''));
    $list = flashcards::format_list($deck['cards']);
    // Cards created on ai.php are put into the form; they are saved with the form.
    $carddraft = $aidraft ? ai_assistant::get_draft($cm->id, 'text') : null;
    $draftinserted = $carddraft && (int) $carddraft['pageid'] === $pageid && (int) $carddraft['blockid'] === $blockid
        && $carddraft['type'] === $type;
    if ($draftinserted) {
        $list = $carddraft['html'];
        ai_assistant::clear_draft($cm->id, 'text');
    }
    $form = new flashcards_block_form($url);
    $form->set_data([
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'cards' => $list,
        'shuffle' => $block ? (int) $deck['shuffle'] : 1,
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $cards = flashcards::parse_list((string) $data->cards)['cards'];
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::FLASHCARDS);
        $manager->update_block($savedid, flashcards::encode($cards, !empty($data->shuffle)), FORMAT_PLAIN);
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    if ($draftinserted) {
        echo $OUTPUT->notification(get_string('flashcards:draftinserted', 'mod_learningunit'), 'info');
    }
    echo mod_learningunit_ai_button('text', ai_assistant::text_available($context), $aiparams);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($type === block_types::IMAGE) {
    $settings = media_block::decode($block->content ?? '');
    $fileoptions = media_block::image_file_options();
    $draftitemid = file_get_submitted_draft_itemid('imagefile');
    file_prepare_draft_area(
        $draftitemid,
        $context->id,
        'mod_learningunit',
        content_manager::FILEAREA_BLOCK,
        $blockid ?: null,
        $fileoptions
    );
    $formvalues = [
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'imagefile' => $draftitemid,
        'alt' => $settings['alt'] ?? '',
        'decorative' => $settings['decorative'] ?? 0,
        'caption' => $settings['caption'] ?? '',
        'attribution' => $settings['attribution'] ?? '',
    ];
    // A picture created on ai.php replaces the picture in the file manager; it is saved with the form.
    $imagedraft = ai_assistant::get_draft($cm->id, 'image');
    $imagedraftmatches = $imagedraft && (int) $imagedraft['pageid'] === $pageid && (int) $imagedraft['blockid'] === $blockid;
    $aiimageinserted = false;
    if ($aiimage && $imagedraftmatches && ai_assistant::copy_draft_image($imagedraft, $draftitemid)) {
        $aiimageinserted = true;
        $formvalues['alt'] = core_text::substr($imagedraft['description'], 0, 255);
        $formvalues['decorative'] = 0;
        $formvalues['attribution'] = get_string('ai:imageattribution', 'mod_learningunit');
    }
    $form = new image_block_form($url, ['fileoptions' => $fileoptions]);
    $form->set_data($formvalues);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::IMAGE);
        $oldfile = $blockid ? media_block::get_image_file($context, $blockid) : null;
        file_save_draft_area_files(
            $data->imagefile,
            $context->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $savedid,
            $fileoptions
        );
        $newfile = media_block::get_image_file($context, $savedid);
        $filechanged = !$oldfile || !$newfile || $oldfile->get_contenthash() !== $newfile->get_contenthash();
        $newsettings = (array) $data;
        // Links to licence and source belong to the picture; they are kept as long as the picture stays.
        $newsettings['licenseurl'] = $filechanged ? '' : ($settings['licenseurl'] ?? '');
        $newsettings['sourceurl'] = $filechanged ? '' : ($settings['sourceurl'] ?? '');
        // Pictures from the image pool or Wikimedia Commons: title, author and licence are fetched
        // from there, unless the teacher has entered an own text for this picture.
        $attribution = trim((string) $data->attribution);
        $ownattribution = $attribution !== '' && !($filechanged && $attribution === ($settings['attribution'] ?? ''));
        if ($newfile && !$ownattribution) {
            $external = media_block::fetch_external_attribution($newfile);
            if ($external) {
                $newsettings = array_merge($newsettings, $external);
            }
        }
        // The label "KI-generiert" belongs to the picture: it stays as long as this picture is used.
        $newsettings['aihash'] = $filechanged ? '' : ($settings['aihash'] ?? '');
        if ($newfile && $imagedraftmatches && $newfile->get_contenthash() === $imagedraft['contenthash']) {
            $newsettings['aihash'] = $newfile->get_contenthash();
            ai_assistant::clear_draft($cm->id, 'image');
        }
        $manager->update_block($savedid, media_block::encode(block_types::IMAGE, $newsettings), FORMAT_PLAIN);
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    if ($aiimageinserted) {
        echo $OUTPUT->notification(get_string('ai:imageinserted', 'mod_learningunit'), 'info');
    }
    $aibuttons = mod_learningunit_ai_button('svg', ai_assistant::text_available($context), $aiparams)
        . mod_learningunit_ai_button('image', ai_assistant::image_available($context), $aiparams);
    if ($aibuttons !== '') {
        echo html_writer::div($aibuttons, 'd-flex flex-wrap gap-3');
    }
    // Site administrators see why the button for AI pictures is missing.
    if (ai_assistant::is_installed() && has_capability('moodle/site:config', context_system::instance())) {
        $reason = ai_assistant::unavailable_message($context, true);
        if ($reason !== null) {
            echo html_writer::div(get_string('ai:imageunavailableadmin', 'mod_learningunit', $reason), 'small text-muted mb-3');
        }
    }
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($type === block_types::VIDEO) {
    $settings = media_block::decode($block->content ?? '');
    $form = new video_block_form($url);
    $form->set_data([
        'id' => $cm->id,
        'pageid' => $pageid,
        'blockid' => $blockid,
        'width' => $block->width ?? block_layout::FULL,
        'videourl' => $settings['url'] ?? '',
        'videotitle' => $settings['title'] ?? '',
        'caption' => $settings['caption'] ?? '',
    ]);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $savedid = $blockid ?: $manager->add_block($pageid, block_types::VIDEO);
        $settings = ['url' => $data->videourl, 'title' => $data->videotitle, 'caption' => $data->caption];
        $manager->update_block($savedid, media_block::encode(block_types::VIDEO, $settings), FORMAT_PLAIN);
        $manager->set_block_width($savedid, (int) $data->width);
        redirect($returnurl);
    }
    echo $OUTPUT->header();
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

$editoroptions = editor_options::for_context($context);
$formdata = (object) [
    'id' => $cm->id,
    'pageid' => $pageid,
    'blockid' => $blockid,
    'type' => $type,
    'width' => $block->width ?? block_layout::FULL,
    'content' => $block->content ?? '',
    'contentformat' => $block->contentformat ?? FORMAT_HTML,
];
$formdata = file_prepare_standard_editor(
    $formdata,
    'content',
    $editoroptions,
    $context,
    'mod_learningunit',
    content_manager::FILEAREA_BLOCK,
    $blockid ?: null
);

// A text created on ai.php is put into the editor; it is saved with the form.
$textdraftinserted = false;
$textdraft = $aidraft ? ai_assistant::get_draft($cm->id, 'text') : null;
$textdraftmatches = $textdraft && (int) $textdraft['pageid'] === $pageid && (int) $textdraft['blockid'] === $blockid;
if ($textdraftmatches && $textdraft['type'] === $type) {
    $formdata->content_editor['text'] = $textdraft['html'];
    $formdata->content_editor['format'] = FORMAT_HTML;
    ai_assistant::clear_draft($cm->id, 'text');
    $textdraftinserted = true;
}

$form = new block_form($url, ['type' => $type, 'editoroptions' => $editoroptions]);
$form->set_data($formdata);

if ($form->is_cancelled()) {
    redirect($returnurl);
}
if ($data = $form->get_data()) {
    $savedid = $blockid ?: $manager->add_block($pageid, $type);
    $data = file_postupdate_standard_editor(
        $data,
        'content',
        $editoroptions,
        $context,
        'mod_learningunit',
        content_manager::FILEAREA_BLOCK,
        $savedid
    );
    $manager->update_block($savedid, $data->content, (int) $data->contentformat);
    $manager->set_block_width($savedid, (int) $data->width);
    redirect($returnurl);
}

echo $OUTPUT->header();
if ($textdraftinserted) {
    echo $OUTPUT->notification(get_string('ai:draftinserted', 'mod_learningunit'), 'info');
}
echo mod_learningunit_ai_button('text', ai_assistant::text_available($context), $aiparams);
$form->display();
echo $OUTPUT->footer();
