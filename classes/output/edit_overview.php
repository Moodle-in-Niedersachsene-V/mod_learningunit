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

namespace mod_learningunit\output;

use mod_learningunit\local\block_layout;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\flashcards;
use mod_learningunit\local\textentry;
use mod_learningunit\local\graph;
use mod_learningunit\local\media_block;
use mod_learningunit\local\page_rules;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\worksheet;

/**
 * Overview of pages and blocks in the editor.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class edit_overview implements \renderable, \templatable {
    /**
     * Create the overview.
     *
     * @param \cm_info $cm The course module.
     * @param content_manager $manager The content of the unit.
     */
    public function __construct(
        /** @var \cm_info The course module. */
        private readonly \cm_info $cm,
        /** @var content_manager The content of the unit. */
        private readonly content_manager $manager,
    ) {
    }

    /**
     * Export data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $CFG;
        $context = $this->cm->context;
        $externalhelp = $output->help_icon('externalimages', 'mod_learningunit');
        $questionblocks = new question_blocks($context);
        $pagesbyid = $this->manager->get_pages();
        $pageids = array_map('intval', array_keys($pagesbyid));
        $pages = array_values($pagesbyid);
        $pagecount = count($pages);
        $pagedata = [];
        $aiquestions = \mod_learningunit\local\ai_assistant::text_available($context);
        $aihelp = $aiquestions ? $output->help_icon('ai:questionsbutton', 'mod_learningunit') : '';

        foreach ($pages as $index => $page) {
            $blocks = array_values($this->manager->get_blocks($page->id));
            $blockcount = count($blocks);
            $blockdata = [];
            foreach ($blocks as $blockindex => $block) {
                $warnings = [];
                if ($block->type === block_types::QUESTION) {
                    $preview = $questionblocks->get_question_name($block->id) ?:
                        get_string('noquestionchosen', 'mod_learningunit');
                } else if ($block->type === block_types::WORKSHEET) {
                    $fields = worksheet::count_fields((string) $block->content);
                    $preview = get_string('worksheet:fieldcount', 'mod_learningunit', $fields) . ' – '
                        . shorten_text(worksheet::preview_text((string) $block->content), 140);
                    if (!$questionblocks->get_entryid((int) $block->id)) {
                        $warnings[] = ['text' => get_string('worksheet:noquestion', 'mod_learningunit'), 'help' => ''];
                    }
                } else if ($block->type === block_types::GRAPH) {
                    $preview = shorten_text(graph::preview((string) $block->content), 160);
                } else if ($block->type === block_types::TEXTENTRY) {
                    $preview = shorten_text(textentry::preview((string) $block->content), 160);
                } else if ($block->type === block_types::FLASHCARDS) {
                    $preview = shorten_text(flashcards::preview((string) $block->content), 160);
                } else if (block_types::is_media($block->type)) {
                    $preview = shorten_text(media_block::preview($context, $block), 160);
                    foreach (media_block::get_warnings($context, $block) as $key) {
                        $warnings[] = ['text' => get_string($key, 'mod_learningunit'), 'help' => ''];
                    }
                } else {
                    $preview = shorten_text(html_to_text($block->content, 0, false), 160);
                    $external = media_block::count_external_images((string) $block->content, $CFG->wwwroot);
                    if ($external) {
                        $warnings[] = [
                            'text' => get_string('warning:externalimages', 'mod_learningunit', $external),
                            'help' => $externalhelp,
                        ];
                    }
                }
                $blockdata[] = [
                    'typename' => block_types::get_name($block->type),
                    'widthname' => (int) $block->width === block_layout::FULL ? '' : block_layout::get_name((int) $block->width),
                    'preview' => $preview,
                    'warnings' => $warnings,
                    'haswarnings' => !empty($warnings),
                    'editurl' => $this->url('/mod/learningunit/editblock.php', ['blockid' => $block->id]),
                    'printurl' => $block->type === block_types::WORKSHEET
                        ? $this->url('/mod/learningunit/print.php', ['blockid' => $block->id]) : '',
                    'solutionurl' => $block->type === block_types::WORKSHEET
                        ? $this->url('/mod/learningunit/print.php', ['blockid' => $block->id, 'solution' => 1]) : '',
                    'deleteurl' => $this->url('/mod/learningunit/edit.php', ['action' => 'deleteblock', 'itemid' => $block->id]),
                    'upurl' => $this->action_url('blockup', $block->id),
                    'downurl' => $this->action_url('blockdown', $block->id),
                    'canup' => $blockindex > 0,
                    'candown' => $blockindex < $blockcount - 1,
                ];
            }
            $addblock = [];
            foreach (block_types::all() as $type) {
                $addblock[] = [
                    'name' => block_types::get_name($type),
                    'url' => $this->url('/mod/learningunit/editblock.php', ['pageid' => $page->id, 'type' => $type]),
                ];
            }
            $pagedata[] = [
                'number' => $index + 1,
                'title' => format_string($page->title, true, ['context' => $context]),
                'blocks' => $blockdata,
                'hasblocks' => !empty($blockdata),
                'addblock' => $addblock,
                'editurl' => $this->url('/mod/learningunit/editpage.php', ['pageid' => $page->id]),
                'ruleurl' => $this->url('/mod/learningunit/editrule.php', ['pageid' => $page->id]),
                'aiquestionsurl' => $aiquestions
                    ? $this->url('/mod/learningunit/ai.php', ['mode' => 'questions', 'pageid' => $page->id])
                    : '',
                'aihelp' => $aihelp,
                'rulesummary' => page_rules::describe($page, $pagesbyid),
                'rulewarning' => page_rules::has_rule($page) && !page_rules::is_usable($page, $pageids),
                'deleteurl' => $this->url('/mod/learningunit/edit.php', ['action' => 'deletepage', 'itemid' => $page->id]),
                'previewurl' => $this->url('/mod/learningunit/view.php', ['pageid' => $page->id]),
                'pageprinturl' => $blockdata ? $this->url('/mod/learningunit/print.php', ['pageid' => $page->id]) : '',
                'pagesolutionurl' => $blockdata
                    ? $this->url('/mod/learningunit/print.php', ['pageid' => $page->id, 'solution' => 1]) : '',
                'upurl' => $this->action_url('pageup', $page->id),
                'downurl' => $this->action_url('pagedown', $page->id),
                'canup' => $index > 0,
                'candown' => $index < $pagecount - 1,
            ];
        }

        return [
            'pages' => $pagedata,
            'haspages' => !empty($pagedata),
            'addpageurl' => $this->url('/mod/learningunit/editpage.php', []),
            'questionbankurl' => (new \moodle_url('/question/edit.php', ['cmid' => $this->cm->id]))->out(false),
            'copyquestionsurl' => $this->url('/mod/learningunit/copyquestions.php', []),
            'exporturl' => $this->url('/mod/learningunit/export.php', ['sesskey' => sesskey()]),
            'importurl' => $this->url('/mod/learningunit/import.php', []),
            'scormurl' => $this->url('/mod/learningunit/scorm.php', []),
            'textsurl' => has_capability('mod/learningunit:reviewtexts', $context)
                ? $this->url('/mod/learningunit/texts.php', []) : '',
            'viewurl' => $this->url('/mod/learningunit/view.php', []),
        ];
    }

    /**
     * URL with the course module id.
     *
     * @param string $path The script path.
     * @param array $params Further parameters.
     * @return string
     */
    private function url(string $path, array $params): string {
        return (new \moodle_url($path, ['id' => $this->cm->id] + $params))->out(false);
    }

    /**
     * URL of a move action, protected by the session key.
     *
     * @param string $action The action.
     * @param int $itemid The page or block id.
     * @return string
     */
    private function action_url(string $action, int $itemid): string {
        return $this->url('/mod/learningunit/edit.php', ['action' => $action, 'itemid' => $itemid, 'sesskey' => sesskey()]);
    }
}
