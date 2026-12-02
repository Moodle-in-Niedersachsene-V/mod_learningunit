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
 * Rules that decide where learners go after a page (guided navigation only).
 *
 * A rule belongs to a page and looks at the questions of a source page: this page or an
 * earlier one, for example an entry test on page 1. If at least the threshold in percent
 * of the marks is reached, learners continue with the pass target, otherwise with the
 * fail target. A target is a page, the next page in order (NEXT) or the end of the unit (END).
 *
 * Stored in learningunit_page: rulesource (0 = no rule), rulethreshold, rulepass, rulefail.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_rules {
    /** @var int Target: the next page in order. */
    public const NEXT = 0;

    /** @var int Target: the end of the unit. */
    public const END = -1;

    /**
     * Whether a page has a rule.
     *
     * @param \stdClass $page The page record.
     * @return bool
     */
    public static function has_rule(\stdClass $page): bool {
        return (int) ($page->rulesource ?? 0) > 0;
    }

    /**
     * Whether the rule of a page can be used with the current page order.
     *
     * The source must be this page or an earlier one; page targets must exist.
     *
     * @param \stdClass $page The page.
     * @param int[] $pageids Page ids in order.
     * @return bool
     */
    public static function is_usable(\stdClass $page, array $pageids): bool {
        if (!self::has_rule($page)) {
            return false;
        }
        $pageids = array_values(array_map('intval', $pageids));
        $position = array_search((int) $page->id, $pageids, true);
        $sourceposition = array_search((int) $page->rulesource, $pageids, true);
        if ($position === false || $sourceposition === false || $sourceposition > $position) {
            return false;
        }
        foreach ([(int) $page->rulepass, (int) $page->rulefail] as $target) {
            if ($target > 0 && (!in_array($target, $pageids, true) || $target === (int) $page->id)) {
                return false;
            }
        }
        return true;
    }

    /**
     * The target of a page after the source questions have been finished.
     *
     * @param \stdClass $page The page with a rule.
     * @param float $percent Reached marks of the source page in percent.
     * @return int Page id, NEXT or END.
     */
    public static function decide(\stdClass $page, float $percent): int {
        $passed = $percent + 0.00001 >= (float) $page->rulethreshold;
        return (int) ($passed ? $page->rulepass : $page->rulefail);
    }

    /**
     * Resolve NEXT to the page after the given page; END and page ids stay.
     *
     * @param int $target The target.
     * @param int $pageid The page the rule belongs to.
     * @param int[] $pageids Page ids in order.
     * @return int Page id or END.
     */
    public static function resolve(int $target, int $pageid, array $pageids): int {
        if ($target !== self::NEXT) {
            return $target;
        }
        $pageids = array_values(array_map('intval', $pageids));
        $position = array_search($pageid, $pageids, true);
        return ($position !== false && isset($pageids[$position + 1])) ? $pageids[$position + 1] : self::END;
    }

    /**
     * Short description of a rule for the editor.
     *
     * @param \stdClass $page The page.
     * @param \stdClass[] $pages All pages in order, indexed by id.
     * @return string Empty if the page has no rule.
     */
    public static function describe(\stdClass $page, array $pages): string {
        if (!self::has_rule($page)) {
            return '';
        }
        $numbers = array_flip(array_map('intval', array_keys($pages)));
        $a = [
            'source' => isset($numbers[(int) $page->rulesource]) ? $numbers[(int) $page->rulesource] + 1 : '?',
            'threshold' => (int) $page->rulethreshold,
            'pass' => self::target_name((int) $page->rulepass, $numbers),
            'fail' => self::target_name((int) $page->rulefail, $numbers),
        ];
        return get_string('rulesummary', 'mod_learningunit', $a);
    }

    /**
     * Name of a target for descriptions and selects.
     *
     * @param int $target Page id, NEXT or END.
     * @param array $numbers Page id => position (0 based).
     * @return string
     */
    private static function target_name(int $target, array $numbers): string {
        if ($target === self::NEXT) {
            return get_string('ruletargetnext', 'mod_learningunit');
        }
        if ($target === self::END) {
            return get_string('ruletargetend', 'mod_learningunit');
        }
        return isset($numbers[$target])
            ? get_string('pagenumber', 'mod_learningunit', $numbers[$target] + 1)
            : get_string('ruletargetmissing', 'mod_learningunit');
    }

    /**
     * Options for the target selects of the rule form.
     *
     * @param \stdClass[] $pages All pages in order, indexed by id.
     * @param int $pageid The page the rule belongs to (not offered as target).
     * @param \context $context The context for the titles.
     * @return array Target => name.
     */
    public static function target_options(array $pages, int $pageid, \context $context): array {
        $options = [
            self::NEXT => get_string('ruletargetnext', 'mod_learningunit'),
            self::END => get_string('ruletargetend', 'mod_learningunit'),
        ];
        $number = 0;
        foreach ($pages as $page) {
            $number++;
            if ((int) $page->id === $pageid) {
                continue;
            }
            $options[(int) $page->id] = get_string('pagenumber', 'mod_learningunit', $number) . ': '
                . format_string($page->title, true, ['context' => $context]);
        }
        return $options;
    }
}
