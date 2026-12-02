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
 * Guided navigation: the first page, every page the learner has viewed and the page after
 * a viewed page. With the rule "next page only after answering", the page after a page
 * with unfinished questions stays closed. Free navigation: every page.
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

    /**
     * Create the navigation of one learner.
     *
     * @param int $mode GUIDED or FREE.
     * @param int[] $pageids Page ids in order.
     * @param int[] $viewedpageids Pages the learner has viewed.
     * @param int[] $blockingpageids Pages with unfinished questions whose next page waits for them.
     */
    public function __construct(
        /** @var int GUIDED or FREE. */
        private readonly int $mode,
        array $pageids,
        array $viewedpageids,
        array $blockingpageids = []
    ) {
        $this->pageids = array_values(array_map('intval', $pageids));
        $this->viewed = array_fill_keys(array_map('intval', $viewedpageids), true);
        $this->blocking = array_fill_keys(array_map('intval', $blockingpageids), true);
    }

    /**
     * Navigation of one user in a learning unit.
     *
     * Managers and guests may open every page. The rule "next page only after answering" only applies
     * to guided navigation and to users who answer questions.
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
        $pageids = array_map('intval', array_keys($manager->get_pages()));
        // Guests have no stored progress, so they could never get past the first page.
        $mode = ($canmanage || isguestuser($userid)) ? self::FREE : (int) ($unit->navigation ?? self::GUIDED);
        $blocking = [];
        if ($mode === self::GUIDED && !empty($unit->requireanswered) && $canattempt) {
            $attemptmanager = new attempt_manager($unit, $context);
            $attempt = $attemptmanager->get_attempt($userid);
            $quba = $attempt ? $attemptmanager->load_usage($attempt) : null;
            $blocking = $attemptmanager->get_unfinished_pageids($attempt, $quba, $manager->get_all_question_blocks());
        }
        $viewed = (new progress($unit))->get_viewed_pageids($userid);
        return new self($mode, $pageids, $viewed, $blocking);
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
     * Page ids the learner may open, in page order.
     *
     * @return int[]
     */
    public function get_reachable_pageids(): array {
        if ($this->is_free() || !$this->pageids) {
            return $this->pageids;
        }
        $reachable = [];
        $previousopen = true;
        foreach ($this->pageids as $pageid) {
            if ($previousopen || isset($this->viewed[$pageid])) {
                $reachable[] = $pageid;
            }
            // The next page opens once this page has been viewed and its questions do not block.
            $previousopen = isset($this->viewed[$pageid]) && !isset($this->blocking[$pageid]);
        }
        return $reachable;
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
