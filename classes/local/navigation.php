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

namespace mod_learningunit\local;

/**
 * Which pages of a learning unit a learner may open.
 *
 * Guided navigation follows the way of the learner: from the first page to the next one,
 * or to the target of a page rule (page_rules). A page opens when the page before it on the
 * way has been viewed and does not block (unfinished questions with "next page only after
 * answering", or a rule whose source questions are not finished yet). Pages viewed earlier
 * stay open. Pages that a rule jumped over are skipped; their questions do not count.
 *
 * Free navigation: every page is open, rules are not used.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class navigation {
    /** @var int Learners go page by page; viewed pages can be opened again. */
    public const GUIDED = 0;

    /** @var int Learners open any page from the table of contents. */
    public const FREE = 1;

    /** @var int[] Page ids in order. */
    private array $pageids;

    /** @var array<int, true> Viewed page ids as keys. */
    private array $viewed;

    /** @var array<int, true> Pages whose following page stays closed, as keys. */
    private array $blocking;

    /** @var array<int, int|null> Rule decisions: page id => target page id or END, null if open. */
    private array $decisions;

    /** @var array|null Cached way: ['path' => int[], 'ended' => bool]. */
    private ?array $way = null;

    /**
     * Create the navigation of one learner.
     *
     * @param int $mode GUIDED or FREE.
     * @param int[] $pageids Page ids in order.
     * @param int[] $viewedpageids Pages the learner has viewed.
     * @param int[] $blockingpageids Pages with unfinished questions whose next page waits for them.
     * @param array<int, int|null> $decisions Rule decisions: page id => target page id or END, null if not decided.
     */
    public function __construct(
        /** @var int GUIDED or FREE. */
        private readonly int $mode,
        array $pageids,
        array $viewedpageids,
        array $blockingpageids = [],
        array $decisions = []
    ) {
        $this->pageids = array_values(array_map('intval', $pageids));
        $this->viewed = array_fill_keys(array_map('intval', $viewedpageids), true);
        $this->blocking = array_fill_keys(array_map('intval', $blockingpageids), true);
        $this->decisions = [];
        foreach ($decisions as $pageid => $target) {
            $this->decisions[(int) $pageid] = $target === null ? null : (int) $target;
        }
    }

    /**
     * Navigation of one user in a learning unit.
     *
     * Managers and guests may open every page. The rule "next page only after answering" and the
     * page rules only apply to guided navigation and to users who answer questions.
     *
     * @param \stdClass $unit The learning unit.
     * @param \context_module $context The module context.
     * @param int $userid The user.
     * @param bool $canmanage Whether the user may edit the unit.
     * @param bool $canattempt Whether the user answers questions.
     * @return self
     */
    public static function for_user(
        \stdClass $unit,
        \context_module $context,
        int $userid,
        bool $canmanage,
        bool $canattempt
    ): self {
        $manager = new content_manager($unit, $context);
        $pages = $manager->get_pages();
        $pageids = array_map('intval', array_keys($pages));
        // Guests have no stored progress, so they could never get past the first page.
        $mode = ($canmanage || isguestuser($userid)) ? self::FREE : (int) ($unit->navigation ?? self::GUIDED);
        $viewed = (new progress($unit))->get_viewed_pageids($userid);
        if ($mode === self::FREE) {
            return new self($mode, $pageids, $viewed);
        }

        $attemptmanager = new attempt_manager($unit, $context);
        $attempt = $canattempt ? $attemptmanager->get_attempt($userid) : null;
        $quba = $attempt ? $attemptmanager->load_usage($attempt) : null;
        $blocks = $manager->get_all_question_blocks();

        $blocking = [];
        if (!empty($unit->requireanswered) && $canattempt) {
            $blocking = $attemptmanager->get_unfinished_pageids($attempt, $quba, $blocks);
        }

        // Rules: decided once the questions of the source page are finished.
        $decisions = [];
        foreach ($pages as $page) {
            if (!page_rules::is_usable($page, $pageids)) {
                continue;
            }
            $sourceblocks = array_filter($blocks, fn($block) => (int) $block->pageid === (int) $page->rulesource);
            $result = $attemptmanager->get_page_result($attempt, $quba, $sourceblocks);
            if (!$result['questions']) {
                // Without questions on the source page the rule cannot be decided and is not used.
                continue;
            }
            if (!$canattempt) {
                continue;
            }
            $decisions[(int) $page->id] = $result['finished']
                ? page_rules::resolve(page_rules::decide($page, $result['percent']), (int) $page->id, $pageids)
                : null;
        }
        return new self($mode, $pageids, $viewed, $blocking, $decisions);
    }

    /**
     * Valid navigation modes.
     *
     * @return int[]
     */
    public static function modes(): array {
        return [self::GUIDED, self::FREE];
    }

    /**
     * Whether learners may open any page.
     *
     * @return bool
     */
    public function is_free(): bool {
        return $this->mode === self::FREE;
    }

    /**
     * Where a page leads to in guided navigation.
     *
     * @param int $pageid The page id.
     * @return int|null Page id, page_rules::END, or null while a rule is not decided yet.
     */
    public function get_successor(int $pageid): ?int {
        if (array_key_exists($pageid, $this->decisions)) {
            return $this->decisions[$pageid];
        }
        return page_rules::resolve(page_rules::NEXT, $pageid, $this->pageids);
    }

    /**
     * The way of the learner through the unit (guided navigation).
     *
     * @return array ['path' => int[] page ids in the order walked, 'ended' => bool end of the unit reached]
     */
    private function get_way(): array {
        if ($this->way !== null) {
            return $this->way;
        }
        $path = [];
        $ended = false;
        $current = $this->pageids[0] ?? null;
        while ($current !== null) {
            $path[] = $current;
            if (!isset($this->viewed[$current]) || isset($this->blocking[$current])) {
                break;
            }
            $next = $this->get_successor($current);
            if ($next === null) {
                break;
            }
            if ($next === page_rules::END) {
                $ended = true;
                break;
            }
            if (in_array($next, $path, true) || !in_array($next, $this->pageids, true)) {
                // A rule leads back to a page on the way: the way ends here.
                break;
            }
            $current = $next;
        }
        $this->way = ['path' => $path, 'ended' => $ended];
        return $this->way;
    }

    /**
     * Page ids the learner may open, in page order.
     *
     * @return int[]
     */
    public function get_reachable_pageids(): array {
        if ($this->is_free() || !$this->pageids) {
            return $this->pageids;
        }
        $path = $this->get_way()['path'];
        return array_values(array_filter(
            $this->pageids,
            fn(int $pageid): bool => in_array($pageid, $path, true) || isset($this->viewed[$pageid])
        ));
    }

    /**
     * Pages a rule jumped over: not on the way of the learner and not ahead of it any more.
     *
     * Questions on these pages do not count. Free navigation skips nothing.
     *
     * @return int[]
     */
    public function get_skipped_pageids(): array {
        if ($this->is_free() || !$this->pageids) {
            return [];
        }
        ['path' => $path, 'ended' => $ended] = $this->get_way();
        $positions = array_flip($this->pageids);
        $furthest = max(array_map(fn(int $pageid): int => $positions[$pageid], $path));
        $skipped = [];
        foreach ($this->pageids as $position => $pageid) {
            if (!in_array($pageid, $path, true) && ($ended || $position < $furthest)) {
                $skipped[] = $pageid;
            }
        }
        return $skipped;
    }

    /**
     * Whether the learner has reached the end of the unit.
     *
     * Guided: the way has ended (last page or a rule leading to the end, after viewing).
     * Free: the last page has been viewed.
     *
     * @return bool
     */
    public function has_reached_end(): bool {
        if (!$this->pageids) {
            return false;
        }
        if ($this->is_free()) {
            return isset($this->viewed[(int) end($this->pageids)]);
        }
        return $this->get_way()['ended'];
    }

    /**
     * Target of the "Next" button on a page.
     *
     * @param int $pageid The current page.
     * @return int|null Page id, page_rules::END when the unit ends here, null while the way is closed.
     */
    public function get_next_target(int $pageid): ?int {
        if ($this->is_free()) {
            return page_rules::resolve(page_rules::NEXT, $pageid, $this->pageids);
        }
        if (isset($this->blocking[$pageid])) {
            return null;
        }
        $next = $this->get_successor($pageid);
        if ($next !== null && $next !== page_rules::END && !in_array($next, $this->pageids, true)) {
            return page_rules::resolve(page_rules::NEXT, $pageid, $this->pageids);
        }
        return $next;
    }

    /**
     * Target of the "Previous" button: the page before on the way, else the page before in order.
     *
     * @param int $pageid The current page.
     * @return int|null
     */
    public function get_previous_target(int $pageid): ?int {
        if (!$this->is_free()) {
            $path = $this->get_way()['path'];
            $index = array_search($pageid, $path, true);
            if ($index !== false && $index > 0) {
                return $path[$index - 1];
            }
        }
        $position = array_search($pageid, $this->pageids, true);
        return ($position !== false && $position > 0) ? $this->pageids[$position - 1] : null;
    }

    /**
     * Whether the learner may open a page.
     *
     * @param int $pageid The page id.
     * @return bool
     */
    public function is_reachable(int $pageid): bool {
        return in_array($pageid, $this->get_reachable_pageids(), true);
    }

    /**
     * The page to show when the requested page is closed: the last page the learner may open.
     *
     * @return int|null Null if the unit has no pages.
     */
    public function get_fallback_pageid(): ?int {
        $reachable = $this->get_reachable_pageids();
        return $reachable ? (int) end($reachable) : null;
    }
}
