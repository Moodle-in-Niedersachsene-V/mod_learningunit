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
use mod_learningunit\local\graph;
use mod_learningunit\local\media_block;
use mod_learningunit\local\navigation;
use mod_learningunit\local\page_rules;
use mod_learningunit\local\textentry;

/**
 * One page of a learning unit as learners see it.
 *
 * Question html comes from the question engine (render_question), image and
 * video html from media_block, text and note html from format_text().
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class view_page implements \renderable, \templatable {
    /**
     * Create the page view.
     *
     * @param \cm_info $cm The course module.
     * @param \stdClass[] $pages All pages in order.
     * @param \stdClass $page The page to show.
     * @param \stdClass[] $blocks The blocks of the page in order.
     * @param int[] $viewedpageids Pages the user has viewed.
     * @param bool $canmanage Whether the user may edit the unit.
     * @param string[] $questionhtml Rendered questions, block id => html.
     * @param int[] $slots Slots of the questions on this page.
     * @param bool $canattempt Whether the user may answer questions.
     * @param bool $nextlocked Whether the next page waits for the questions of this page.
     * @param navigation|null $navigation Navigation of the user; null for free navigation.
     * @param \stdClass[] $texts Saved texts of the user in the free text blocks, block id => record.
     * @param bool $printmode Whether the page is shown for printing.
     */
    public function __construct(
        /** @var \cm_info The course module. */
        private readonly \cm_info $cm,
        /** @var \stdClass[] All pages in order. */
        private readonly array $pages,
        /** @var \stdClass The page to show. */
        private readonly \stdClass $page,
        /** @var \stdClass[] The blocks of the page. */
        private readonly array $blocks,
        /** @var int[] Pages the user has viewed. */
        private readonly array $viewedpageids,
        /** @var bool Whether the user may edit the unit. */
        private readonly bool $canmanage,
        /** @var string[] Rendered questions, block id => html. */
        private readonly array $questionhtml = [],
        /** @var int[] Slots of the questions on this page. */
        private readonly array $slots = [],
        /** @var bool Whether the user may answer questions. */
        private readonly bool $canattempt = true,
        /** @var bool Whether the next page waits for the questions of this page. */
        private readonly bool $nextlocked = false,
        /** @var navigation|null Navigation of the user; null for free navigation. */
        private readonly ?navigation $navigation = null,
        /** @var \stdClass[] Saved texts of the user, block id => record. */
        private readonly array $texts = [],
        /** @var bool Whether the page is shown for printing. */
        private readonly bool $printmode = false,
    ) {
    }

    /**
     * Export data for the template.
     *
     * @param \renderer_base $output The renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $context = $this->cm->context;
        $pageids = array_map('intval', array_keys($this->pages));
        $position = array_search((int) $this->page->id, $pageids, true);
        $count = count($pageids);

        $blocks = [];
        $textforms = [];
        foreach ($this->blocks as $block) {
            if (block_types::has_question($block->type)) {
                $html = $this->questionhtml[(int) $block->id] ?? '';
                if ($html === '' && !$this->canattempt) {
                    $html = \html_writer::div(get_string('cannotattempt', 'mod_learningunit'), 'alert alert-secondary');
                }
                if ($html === '') {
                    continue;
                }
                $blocks[] = ['isquestion' => true, 'html' => $html, 'width' => block_layout::clean($block->width)];
                continue;
            }
            if ($block->type === block_types::GRAPH) {
                $html = graph::render((string) $block->content, (new \moodle_url(graph::LIBRARY))->out(false));
                if ($html !== '') {
                    $blocks[] = ['isgraph' => true, 'html' => $html, 'width' => block_layout::clean($block->width)];
                }
                continue;
            }
            if ($block->type === block_types::TEXTENTRY) {
                $blockid = (int) $block->id;
                $html = textentry::render($block, $this->texts[$blockid] ?? null, $this->canattempt, (int) $this->cm->id);
                $blocks[] = ['istextentry' => true, 'html' => $html, 'width' => block_layout::clean($block->width)];
                if ($this->canattempt) {
                    $textforms[] = ['formid' => textentry::form_id($blockid)];
                }
                continue;
            }
            if ($block->type === block_types::FLASHCARDS) {
                $html = flashcards::render((string) $block->content, flashcards::moodle_formatter($context));
                if ($html !== '') {
                    $blocks[] = ['isflashcards' => true, 'html' => $html, 'width' => block_layout::clean($block->width)];
                }
                continue;
            }
            if (block_types::is_media($block->type)) {
                $html = $block->type === block_types::IMAGE
                    ? media_block::render_image($context, $block)
                    : media_block::render_video($context, $block);
                if ($html !== '') {
                    $blocks[] = ['ismedia' => true, 'html' => $html, 'width' => block_layout::clean($block->width)];
                }
                continue;
            }
            $content = file_rewrite_pluginfile_urls(
                $block->content,
                'pluginfile.php',
                $context->id,
                'mod_learningunit',
                content_manager::FILEAREA_BLOCK,
                $block->id
            );
            $blocks[] = [
                'istext' => $block->type === block_types::TEXT,
                'isnote' => $block->type === block_types::NOTE,
                'html' => format_text($content, $block->contentformat, ['context' => $context]),
                'width' => block_layout::clean($block->width),
            ];
        }

        $navigation = $this->navigation ?? new navigation(navigation::FREE, $pageids, $this->viewedpageids);
        $reachable = $navigation->get_reachable_pageids();
        $skipped = $navigation->get_skipped_pageids();
        // Progress counts the pages on the way of the learner: skipped pages are left out.
        $relevant = array_values(array_diff($pageids, $skipped));
        $relevantcount = count($relevant);
        $viewedcount = count(array_intersect($relevant, $this->viewedpageids));
        $toc = [];
        foreach ($this->pages as $tocpage) {
            $tocpageid = (int) $tocpage->id;
            $iscurrent = $tocpageid === (int) $this->page->id;
            $isreachable = in_array($tocpageid, $reachable, true);
            $toc[] = [
                'number' => count($toc) + 1,
                'title' => format_string($tocpage->title, true, ['context' => $context]),
                'url' => $isreachable && !$iscurrent ? $this->page_url($tocpageid) : '',
                'iscurrent' => $iscurrent,
                'isviewed' => in_array($tocpageid, $this->viewedpageids, true),
                'islocked' => !$isreachable && !in_array($tocpageid, $skipped, true),
                'isskipped' => !$isreachable && in_array($tocpageid, $skipped, true),
            ];
        }

        $current = (int) $this->page->id;
        $next = $navigation->get_next_target($current);
        $previous = $navigation->get_previous_target($current);
        $nextlocked = $next === null || ($this->nextlocked && $next !== page_rules::END);
        $hasnext = !$nextlocked && $next !== page_rules::END;
        return [
            'toc' => $toc,
            'hastoc' => $count > 1 && !$this->printmode,
            'pagetitle' => format_string($this->page->title, true, ['context' => $context]),
            'pagenumber' => $position + 1,
            'pagecount' => $count,
            'progress' => $relevantcount ? (int) round($viewedcount * 100 / $relevantcount) : 0,
            'viewedcount' => $viewedcount,
            'relevantcount' => $relevantcount,
            'blocks' => $blocks,
            'hasblocks' => !empty($blocks),
            'hasquestions' => !empty($this->slots),
            'formaction' => $this->page_url($current),
            'sesskey' => sesskey(),
            'slots' => implode(',', $this->slots),
            'hasprev' => $previous !== null,
            'prevurl' => $previous !== null ? $this->page_url($previous) : '',
            'hasnext' => $hasnext,
            'nextlocked' => $nextlocked,
            'nexturl' => $hasnext ? $this->page_url($next) : '',
            'islast' => $next === page_rules::END,
            'endreached' => $navigation->has_reached_end(),
            'canmanage' => $this->canmanage,
            'textforms' => $textforms,
            'savepdfhelp' => $output->help_icon('savepdf', 'mod_learningunit'),
            'savepdfurl' => (new \moodle_url('/mod/learningunit/view.php', [
                'id' => $this->cm->id,
                'pageid' => $current,
                'print' => 1,
            ]))->out(false),
            'printmode' => $this->printmode,
            'pageurl' => $this->page_url($current),
            'unitname' => format_string($this->cm->name, true, ['context' => $context]),
            'textaction' => (new \moodle_url('/mod/learningunit/savetext.php'))->out(false),
            'editurl' => (new \moodle_url('/mod/learningunit/edit.php', ['id' => $this->cm->id]))->out(false),
        ];
    }

    /**
     * URL of a page.
     *
     * @param int $pageid The page id.
     * @return string
     */
    private function page_url(int $pageid): string {
        return (new \moodle_url('/mod/learningunit/view.php', ['id' => $this->cm->id, 'pageid' => $pageid]))->out(false);
    }
}
