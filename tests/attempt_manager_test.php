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

use mod_learningunit\local\attempt_manager;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\question_blocks;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for question blocks, attempts and grades.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(attempt_manager::class)]
#[CoversClass(question_blocks::class)]
final class attempt_manager_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The learning unit. */
    private \stdClass $unit;

    /** @var \context_module Its context. */
    private \context_module $context;

    /** @var content_manager Content of the unit. */
    private content_manager $manager;

    /** @var \stdClass A student. */
    private \stdClass $student;

    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->unit = $generator->create_module('learningunit', ['course' => $this->course->id, 'grade' => 10]);
        $this->context = \context_module::instance($this->unit->cmid);
        $this->manager = new content_manager($this->unit, $this->context);
    }

    /**
     * Create a true/false question in the unit's question bank (correct answer: true).
     *
     * @return int The question bank entry id.
     */
    private function create_question(): int {
        global $DB;
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => $this->context->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        return (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
    }

    /**
     * Create a page with one question block.
     *
     * @param int $entryid The question bank entry id.
     * @return array [page id, block id]
     */
    private function create_question_page(int $entryid): array {
        $pageid = $this->manager->add_page('Quiz page');
        $blockid = $this->manager->add_block($pageid, block_types::QUESTION);
        $this->manager->set_block_question($blockid, $entryid);
        return [$pageid, $blockid];
    }

    /**
     * Answer the true/false question of a slot and check it.
     *
     * @param attempt_manager $attemptmanager The attempt manager.
     * @param \stdClass $attempt The attempt.
     * @param int $slot The slot.
     * @param int $answer 1 for true, 0 for false.
     */
    private function answer(attempt_manager $attemptmanager, \stdClass $attempt, int $slot, int $answer): void {
        $quba = $attemptmanager->load_usage($attempt);
        $prefix = $quba->get_field_prefix($slot);
        $attemptmanager->process($attempt, $quba, [
            'slots' => (string) $slot,
            $prefix . ':sequencecheck' => $quba->get_question_attempt($slot)->get_sequence_check_count(),
            $prefix . 'answer' => $answer,
            $prefix . '-submit' => 1,
        ]);
    }

    /**
     * A block refers to the question and shows its name in the editor.
     */
    public function test_block_refers_to_question(): void {
        $entryid = $this->create_question();
        [, $blockid] = $this->create_question_page($entryid);

        $questionblocks = new question_blocks($this->context);
        $this->assertSame($entryid, $questionblocks->get_entryid($blockid));
        $this->assertNotNull($questionblocks->get_questionid($blockid));
        $this->assertNotSame('', $questionblocks->get_question_name($blockid));
    }

    /**
     * Questions of another context cannot be linked.
     */
    public function test_question_of_other_context_is_refused(): void {
        global $DB;
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_system::instance()->id]);
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        $entryid = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
        $pageid = $this->manager->add_page('Page');
        $blockid = $this->manager->add_block($pageid, block_types::QUESTION);

        $this->expectException(\moodle_exception::class);
        $this->manager->set_block_question($blockid, $entryid);
    }

    /**
     * A correct answer finishes the question, stores the marks and writes the grade.
     */
    public function test_correct_answer_is_graded(): void {
        global $DB;
        [$pageid, $blockid] = $this->create_question_page($this->create_question());
        $attemptmanager = new attempt_manager($this->unit, $this->context);
        $attempt = $attemptmanager->get_or_create_attempt($this->student->id);
        $quba = $attemptmanager->load_usage($attempt);

        $slots = $attemptmanager->ensure_slots($attempt, $quba, $this->manager->get_question_blocks($pageid));
        $this->assertCount(1, $slots);
        $this->assertFalse($attemptmanager->are_finished($quba, array_values($slots)));

        $this->answer($attemptmanager, $attempt, $slots[$blockid], 1);

        $stored = $DB->get_record('learningunit_attempt', ['id' => $attempt->id]);
        $this->assertEquals(1, (float) $stored->sumgrades);
        $this->assertEquals(1, (float) $stored->maxgrades);
        $this->assertTrue($attemptmanager->are_finished($attemptmanager->load_usage($stored), array_values($slots)));
        $grades = grade_get_grades($this->course->id, 'mod', 'learningunit', $this->unit->id, $this->student->id);
        $this->assertEquals(10, (float) $grades->items[0]->grades[$this->student->id]->grade);
    }

    /**
     * A wrong answer gives no marks; without hints the interactive behaviour allows only one try.
     */
    public function test_wrong_answer_without_hints(): void {
        global $DB;
        [$pageid, $blockid] = $this->create_question_page($this->create_question());
        $attemptmanager = new attempt_manager($this->unit, $this->context);
        $attempt = $attemptmanager->get_or_create_attempt($this->student->id);
        $slots = $attemptmanager->ensure_slots(
            $attempt,
            $attemptmanager->load_usage($attempt),
            $this->manager->get_question_blocks($pageid)
        );

        $this->answer($attemptmanager, $attempt, $slots[$blockid], 0);

        $stored = $DB->get_record('learningunit_attempt', ['id' => $attempt->id]);
        $this->assertEquals(0, (float) $stored->sumgrades);
        $this->assertEquals(1, (float) $stored->maxgrades);
        $this->assertTrue($attemptmanager->are_finished($attemptmanager->load_usage($stored), array_values($slots)));
        $grades = grade_get_grades($this->course->id, 'mod', 'learningunit', $this->unit->id, $this->student->id);
        $this->assertEquals(0, (float) $grades->items[0]->grades[$this->student->id]->grade);
    }

    /**
     * Slots are created once; the layout keeps them for the next visit.
     */
    public function test_slots_are_kept(): void {
        [$pageid, $blockid] = $this->create_question_page($this->create_question());
        $attemptmanager = new attempt_manager($this->unit, $this->context);
        $attempt = $attemptmanager->get_or_create_attempt($this->student->id);
        $first = $attemptmanager->ensure_slots(
            $attempt,
            $attemptmanager->load_usage($attempt),
            $this->manager->get_question_blocks($pageid)
        );

        $again = $attemptmanager->get_or_create_attempt($this->student->id);
        $second = $attemptmanager->ensure_slots(
            $again,
            $attemptmanager->load_usage($again),
            $this->manager->get_question_blocks($pageid)
        );

        $this->assertEquals($attempt->id, $again->id);
        $this->assertSame($first, $second);
        $this->assertSame([$blockid => $first[$blockid]], attempt_manager::decode_layout($again->layout));
    }

    /**
     * Deleting the attempts removes the question usages as well.
     */
    public function test_delete_all_attempts(): void {
        global $DB;
        [$pageid] = $this->create_question_page($this->create_question());
        $attemptmanager = new attempt_manager($this->unit, $this->context);
        $attempt = $attemptmanager->get_or_create_attempt($this->student->id);
        $attemptmanager->ensure_slots(
            $attempt,
            $attemptmanager->load_usage($attempt),
            $this->manager->get_question_blocks($pageid)
        );

        $attemptmanager->delete_all_attempts();

        $this->assertFalse($DB->record_exists('learningunit_attempt', ['learningunitid' => $this->unit->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $attempt->uniqueid]));
    }
}
