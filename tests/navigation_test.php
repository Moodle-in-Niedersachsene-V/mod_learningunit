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

namespace mod_learningunit;

use mod_learningunit\local\content_manager;
use mod_learningunit\local\navigation;
use mod_learningunit\local\page_rules;
use mod_learningunit\local\progress;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the navigation of learners.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(navigation::class)]
#[CoversClass(page_rules::class)]
final class navigation_test extends \advanced_testcase {
    /**
     * Guided: the first page, viewed pages and the page after a viewed page are open.
     */
    public function test_guided(): void {
        $navigation = new navigation(navigation::GUIDED, [10, 20, 30, 40], []);
        $this->assertSame([10], $navigation->get_reachable_pageids());

        $navigation = new navigation(navigation::GUIDED, [10, 20, 30, 40], [10]);
        $this->assertSame([10, 20], $navigation->get_reachable_pageids());
        $this->assertFalse($navigation->is_reachable(30));
        $this->assertSame(20, $navigation->get_fallback_pageid());

        // A page viewed earlier stays open even if the way to it is closed now (page moved).
        $navigation = new navigation(navigation::GUIDED, [10, 20, 30, 40], [10, 40]);
        $this->assertSame([10, 20, 40], $navigation->get_reachable_pageids());
    }

    /**
     * Guided with unfinished questions: the page after a blocking page stays closed.
     */
    public function test_guided_blocking(): void {
        $navigation = new navigation(navigation::GUIDED, [10, 20, 30], [10, 20], [20]);
        $this->assertSame([10, 20], $navigation->get_reachable_pageids());

        $navigation = new navigation(navigation::GUIDED, [10, 20, 30], [10, 20], []);
        $this->assertSame([10, 20, 30], $navigation->get_reachable_pageids());
    }

    /**
     * Free: every page is open.
     */
    public function test_free(): void {
        $navigation = new navigation(navigation::FREE, [10, 20, 30], [], [10]);
        $this->assertTrue($navigation->is_free());
        $this->assertSame([10, 20, 30], $navigation->get_reachable_pageids());
        $this->assertSame([], (new navigation(navigation::GUIDED, [], []))->get_reachable_pageids());
        $this->assertNull((new navigation(navigation::GUIDED, [], []))->get_fallback_pageid());
    }

    /**
     * Navigation of a user: learners follow the setting, managers and guests may open every page.
     */
    public function test_for_user(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $first = $manager->add_page('One');
        $second = $manager->add_page('Two');
        $third = $manager->add_page('Three');

        $navigation = navigation::for_user($unit, $context, $student->id, false, true);
        $this->assertSame([$first], $navigation->get_reachable_pageids());

        (new progress($unit))->record_view($student->id, $first);
        $navigation = navigation::for_user($unit, $context, $student->id, false, true);
        $this->assertSame([$first, $second], $navigation->get_reachable_pageids());

        $this->assertSame([$first, $second, $third], navigation::for_user($unit, $context, $student->id, true, true)
            ->get_reachable_pageids());
        $guest = guest_user();
        $this->assertSame([$first, $second, $third], navigation::for_user($unit, $context, $guest->id, false, false)
            ->get_reachable_pageids());

        $unit->navigation = navigation::FREE;
        $this->assertSame([$first, $second, $third], navigation::for_user($unit, $context, $student->id, false, true)
            ->get_reachable_pageids());
    }

    /**
     * A decided rule jumps over pages; an open rule closes the way; END ends the unit.
     */
    public function test_rules(): void {
        // Page 10 leads to 30: page 20 is skipped once page 10 has been viewed.
        $navigation = new navigation(navigation::GUIDED, [10, 20, 30, 40], [10], [], [10 => 30]);
        $this->assertSame([10, 30], $navigation->get_reachable_pageids());
        $this->assertSame([20], $navigation->get_skipped_pageids());
        $this->assertSame(30, $navigation->get_next_target(10));
        $this->assertSame(10, $navigation->get_previous_target(30));

        // Not decided yet: the way stops on page 10.
        $navigation = new navigation(navigation::GUIDED, [10, 20, 30], [10], [], [10 => null]);
        $this->assertSame([10], $navigation->get_reachable_pageids());
        $this->assertNull($navigation->get_next_target(10));
        $this->assertSame([], $navigation->get_skipped_pageids());

        // A rule leading to the end: later pages are skipped, the end is reached.
        $navigation = new navigation(navigation::GUIDED, [10, 20, 30], [10, 20], [], [20 => page_rules::END]);
        $this->assertTrue($navigation->has_reached_end());
        $this->assertSame([30], $navigation->get_skipped_pageids());
        $this->assertSame(page_rules::END, $navigation->get_next_target(20));

        // Without rules the end is the last page.
        $navigation = new navigation(navigation::GUIDED, [10, 20], [10]);
        $this->assertFalse($navigation->has_reached_end());
        $navigation = new navigation(navigation::GUIDED, [10, 20], [10, 20]);
        $this->assertTrue($navigation->has_reached_end());
        $this->assertSame(page_rules::END, $navigation->get_next_target(20));

        // Free navigation ignores decisions.
        $navigation = new navigation(navigation::FREE, [10, 20, 30], [10], [], [10 => 30]);
        $this->assertSame(20, $navigation->get_next_target(10));
        $this->assertSame([], $navigation->get_skipped_pageids());
        $this->assertFalse($navigation->has_reached_end());
    }

    /**
     * Rules: usable only with an earlier or the same source page and existing targets.
     */
    public function test_page_rules(): void {
        $page = (object) ['id' => 20, 'rulesource' => 10, 'rulethreshold' => 80, 'rulepass' => 40, 'rulefail' => 0];
        $this->assertTrue(page_rules::is_usable($page, [10, 20, 30, 40]));
        $this->assertFalse(page_rules::is_usable($page, [20, 10, 30, 40]));
        $this->assertFalse(page_rules::is_usable($page, [10, 20, 30]));
        $this->assertSame(40, page_rules::decide($page, 80.0));
        $this->assertSame(page_rules::NEXT, page_rules::decide($page, 79.9));
        $this->assertSame(30, page_rules::resolve(page_rules::NEXT, 20, [10, 20, 30]));
        $this->assertSame(page_rules::END, page_rules::resolve(page_rules::NEXT, 30, [10, 20, 30]));
        $this->assertFalse(page_rules::has_rule((object) ['id' => 1, 'rulesource' => 0]));
    }

    /**
     * Deleting a page removes rules that use it as source and turns it as target into "next page".
     */
    public function test_delete_page_cleans_rules(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $manager = new content_manager($unit, \context_module::instance($unit->cmid));
        $first = $manager->add_page('One');
        $second = $manager->add_page('Two');
        $third = $manager->add_page('Three');
        $manager->set_page_rule($second, $first, 50, $third, page_rules::END);
        $manager->set_page_rule($third, $second, 50, $first, $second);

        $manager->delete_page($first);
        $page = $DB->get_record('learningunit_page', ['id' => $second]);
        $this->assertEquals(0, $page->rulesource);
        $page = $DB->get_record('learningunit_page', ['id' => $third]);
        $this->assertEquals($second, $page->rulesource);
        $this->assertEquals(page_rules::NEXT, $page->rulepass);
        $this->assertEquals($second, $page->rulefail);

        $this->expectException(\moodle_exception::class);
        $manager->set_page_rule($second, $third, 50, page_rules::NEXT, page_rules::NEXT);
    }
}
