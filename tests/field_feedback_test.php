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
use mod_learningunit\local\field_feedback;
use mod_learningunit\local\worksheet;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the field marks shown while learners may try a worksheet again.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(field_feedback::class)]
final class field_feedback_test extends \advanced_testcase {
    /**
     * Creates a worksheet and an attempt with one slot.
     *
     * @param array $sheet worksheet
     * @return array usage and slot
     */
    private function start(array $sheet): array {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/mod/learningunit/view.php');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Worksheet');
        $blockid = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $blockid, $sheet, 'Worksheet: test');

        $attemptmanager = new attempt_manager($unit, $context);
        $attempt = $attemptmanager->get_or_create_attempt((int) $student->id);
        $quba = $attemptmanager->load_usage($attempt);
        $slots = $attemptmanager->ensure_slots($attempt, $quba, $manager->get_question_blocks($pageid));
        return [$quba, $slots[$blockid], $attemptmanager->get_display_options()];
    }

    /**
     * After a wrong check the cloze fields show right, wrong, feedback and a case hint.
     */
    public function test_cloze_fields_are_marked(): void {
        [$quba, $slot, $options] = $this->start(['html' => '<p>[[!Vogel]] [[Nacht|~* # Owls hunt at night]] [[#40]]</p>']);
        $plain = field_feedback::decorate($quba->render_question($slot, $options), $quba->get_question_attempt($slot));
        $this->assertStringNotContainsString('mod-learningunit-fieldright', $plain);

        $quba->process_action($slot, ['sub1_answer' => 'vogel', 'sub2_answer' => 'Tag', 'sub3_answer' => '40', '-submit' => 1]);
        $html = field_feedback::decorate($quba->render_question($slot, $options), $quba->get_question_attempt($slot));
        $this->assertSame(1, substr_count($html, 'mod-learningunit-fieldright'));
        $this->assertSame(2, substr_count($html, 'mod-learningunit-fieldwrong'));
        $this->assertStringContainsString('Owls hunt at night', $html);
        $this->assertStringContainsString(get_string('worksheet:checkcase', 'mod_learningunit'), $html);
    }

    /**
     * Word bank gaps are marked as well.
     */
    public function test_wordbank_gaps_are_marked(): void {
        [$quba, $slot, $options] = $this->start([
            'html' => '<p>The [[sun]] is a [[star]].</p>',
            'mode' => worksheet::MODE_WORDBANK,
            'distractors' => ['planet'],
        ]);
        $question = $quba->get_question($slot);
        $right2 = (int) $question->get_right_choice_for(2);
        $wrong2 = $right2 === 1 ? 2 : 1;
        $quba->process_action($slot, ['p1' => $question->get_right_choice_for(1), 'p2' => $wrong2, '-submit' => 1]);
        $html = field_feedback::decorate($quba->render_question($slot, $options), $quba->get_question_attempt($slot));
        $this->assertSame(1, substr_count($html, 'mod-learningunit-fieldright'));
        $this->assertSame(1, substr_count($html, 'mod-learningunit-fieldwrong'));
    }
}
