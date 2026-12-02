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
use mod_learningunit\local\media_block;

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
     * @param int[]|null $reachablepageids Pages the user may open; null for all pages.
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
        /** @var int[]|null Pages the user may open; null for all pages. */
        private readonly ?array $reachablepageids = null,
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
        $viewedcount = count(array_intersect($pageids, $this->viewedpageids));

        $blocks = [];
        foreach ($this->blocks as $block) {
            if ($block->type === block_types::QUESTION) {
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

        $reachable = $this->reachablepageids === null ? $pageids : array_map('intval', $this->reachablepageids);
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
                'islocked' => !$isreachable,
            ];
        }

        $hasnext = $position < $count - 1;
        return [
            'toc' => $toc,
            'hastoc' => $count > 1,
            'pagetitle' => format_string($this->page->title, true, ['context' => $context]),
            'pagenumber' => $position + 1,
            'pagecount' => $count,
            'progress' => $count ? (int) round($viewedcount * 100 / $count) : 0,
            'viewedcount' => $viewedcount,
            'blocks' => $blocks,
            'hasblocks' => !empty($blocks),
            'hasquestions' => !empty($this->slots),
            'formaction' => $this->page_url((int) $this->page->id),
            'sesskey' => sesskey(),
            'slots' => implode(',', $this->slots),
            'hasprev' => $position > 0,
            'prevurl' => $position > 0 ? $this->page_url($pageids[$position - 1]) : '',
            'hasnext' => $hasnext && !$this->nextlocked,
            'nextlocked' => $hasnext && $this->nextlocked,
            'nexturl' => $hasnext ? $this->page_url($pageids[$position + 1]) : '',
            'islast' => $position === $count - 1,
            'allviewed' => $count > 0 && $viewedcount === $count,
            'canmanage' => $this->canmanage,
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
