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

namespace mod_learningunit\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_learningunit\local\progress;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the privacy provider.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass The learning unit. */
    private \stdClass $unit;

    /** @var \context_module Its context. */
    private \context_module $context;

    /** @var \stdClass First student. */
    private \stdClass $student1;

    /** @var \stdClass Second student. */
    private \stdClass $student2;

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->student1 = $generator->create_and_enrol($course, 'student');
        $this->student2 = $generator->create_and_enrol($course, 'student');
        $this->unit = $generator->create_module('learningunit', ['course' => $course->id]);
        $this->context = \context_module::instance($this->unit->cmid);
        $pageid = $generator->get_plugin_generator('mod_learningunit')->create_page($this->unit, 'Leaves');
        $progress = new progress($this->unit);
        $progress->record_view($this->student1->id, $pageid);
        $progress->record_view($this->student2->id, $pageid);
    }

    /**
     * The context of the unit is found for a user with progress.
     */
    public function test_get_contexts_for_userid(): void {
        $contexts = provider::get_contexts_for_userid($this->student1->id)->get_contextids();

        $this->assertEquals([$this->context->id], array_values($contexts));
    }

    /**
     * Both students are found in the context.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context, 'mod_learningunit');
        provider::get_users_in_context($userlist);

        $this->assertEqualsCanonicalizing([$this->student1->id, $this->student2->id], $userlist->get_userids());
    }

    /**
     * The viewed pages of a user are exported.
     */
    public function test_export_user_data(): void {
        $contextlist = new approved_contextlist($this->student1, 'mod_learningunit', [$this->context->id]);
        provider::export_user_data($contextlist);

        $data = writer::with_context($this->context)->get_data([get_string('privacy:path:progress', 'mod_learningunit')]);
        $this->assertCount(1, $data->views);
        $this->assertSame('Leaves', $data->views[0]['page']);
    }

    /**
     * Deleting one user keeps the other.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $contextlist = new approved_contextlist($this->student1, 'mod_learningunit', [$this->context->id]);
        provider::delete_data_for_user($contextlist);

        $this->assertFalse($DB->record_exists('learningunit_progress', ['userid' => $this->student1->id]));
        $this->assertTrue($DB->record_exists('learningunit_progress', ['userid' => $this->student2->id]));
    }

    /**
     * Deleting a list of users and deleting the whole context.
     */
    public function test_delete_data_for_users_and_context(): void {
        global $DB;
        $userlist = new approved_userlist($this->context, 'mod_learningunit', [$this->student2->id]);
        provider::delete_data_for_users($userlist);
        $this->assertFalse($DB->record_exists('learningunit_progress', ['userid' => $this->student2->id]));

        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertFalse($DB->record_exists('learningunit_progress', ['learningunitid' => $this->unit->id]));
    }
}
