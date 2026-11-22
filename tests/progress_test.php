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

use mod_learningunit\completion\custom_completion;
use mod_learningunit\local\progress;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for progress and the completion rule "view all pages".
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(progress::class)]
#[CoversClass(custom_completion::class)]
final class progress_test extends \advanced_testcase {
    /**
     * A user who has viewed every page is complete; one page missing is not.
     */
    public function test_completion_after_all_pages(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $student = $generator->create_and_enrol($course, 'student');
        $unit = $generator->create_module('learningunit', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionallpages' => 1,
        ]);
        /** @var \mod_learningunit_generator $unitgenerator */
        $unitgenerator = $generator->get_plugin_generator('mod_learningunit');
        $first = $unitgenerator->create_page($unit, 'First', ['<p>One</p>']);
        $second = $unitgenerator->create_page($unit, 'Second');
        $cm = get_fast_modinfo($course)->get_cm($unit->cmid);
        $progress = new progress($unit);

        $this->assertTrue($progress->record_view($student->id, $first));
        $this->assertFalse($progress->record_view($student->id, $first));
        $completion = new custom_completion($cm, (int) $student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionallpages'));

        $progress->record_view($student->id, $second);
        $this->assertTrue($progress->has_viewed_all($student->id));
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('completionallpages'));
    }

    /**
     * A unit without pages is never complete.
     */
    public function test_empty_unit_is_not_complete(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);

        $this->assertFalse((new progress($unit))->has_viewed_all($student->id));
    }

    /**
     * A page of another unit cannot be recorded.
     */
    public function test_page_of_other_unit_is_refused(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $unit = $generator->create_module('learningunit', ['course' => $course->id]);
        $other = $generator->create_module('learningunit', ['course' => $course->id]);
        $otherpage = $generator->get_plugin_generator('mod_learningunit')->create_page($other, 'Other');

        $this->expectException(\moodle_exception::class);
        (new progress($unit))->record_view($student->id, $otherpage);
    }
}
