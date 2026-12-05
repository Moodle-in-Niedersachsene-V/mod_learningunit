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
use mod_learningunit\local\package;
use mod_learningunit\local\question_blocks;
use mod_learningunit\local\worksheet;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for worksheets: fields in the text become a Cloze question.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(worksheet::class)]
final class worksheet_test extends \advanced_testcase {
    /** @var string A worksheet with all kinds of fields. */
    private const TEXT = '<p>The capital of France is [[Berlin|*Paris|Rome]]. Plants use [[photosynthesis|fotosynthesis]]. '
        . '3,5 + 1 = [[#4,5]] and pi is about [[#3,14±0,01]].</p>';

    /**
     * Fields become Cloze syntax; numbers may use a decimal comma; special characters are escaped.
     */
    public function test_to_cloze(): void {
        $cloze = worksheet::to_cloze(self::TEXT);
        $this->assertSame([], $cloze['errors']);
        $this->assertSame(4, $cloze['fields']);
        $this->assertStringContainsString('{1:MULTICHOICE:Berlin~=Paris~Rome}', $cloze['text']);
        $this->assertStringContainsString('{1:SHORTANSWER:=photosynthesis~=fotosynthesis}', $cloze['text']);
        $this->assertStringContainsString('{1:NUMERICAL:=4.5:0}', $cloze['text']);
        $this->assertStringContainsString('{1:NUMERICAL:=3.14:0.01}', $cloze['text']);

        $escaped = worksheet::to_cloze('<p>[[a/b ~ c # well done}]] and [[<strong>bold</strong>]]</p>');
        $this->assertStringContainsString('{1:SHORTANSWER:=bold}', $escaped['text']);
        $escaped = worksheet::to_cloze('<p>[[a/b ~ c # "well" done]]</p>');
        $this->assertStringContainsString('{1:SHORTANSWER:=a\/b \~ c#\"well\" done}', $escaped['text']);
    }

    /**
     * Invalid fields, Cloze syntax in the text and texts without fields are refused.
     */
    public function test_invalid_fields(): void {
        $errors = worksheet::to_cloze('<p>[[]] [[#abc]] [[*only]] [[a|*b|*c]] {1:SHORTANSWER:=x}</p>')['errors'];
        $this->assertSame(
            ['worksheet:emptyfield', 'worksheet:invalidnumber', 'worksheet:invalidchoice', 'worksheet:invalidchoice',
                'worksheet:clozesyntax'],
            array_column($errors, 1)
        );
        $this->assertSame('worksheet:nofields', worksheet::to_cloze('<p>No fields</p>')['errors'][0][1]);
    }

    /**
     * Saving creates a Cloze question; a changed text creates a new one, an unchanged text keeps it.
     */
    public function test_save_creates_and_replaces_question(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Worksheet');
        $blockid = $manager->add_block($pageid, block_types::WORKSHEET);

        worksheet::save($manager, $context, $course, $blockid, ['html' => self::TEXT], 'Worksheet: test');

        $references = new question_blocks($context);
        $questionid = $references->get_questionid($blockid);
        $question = $DB->get_record('question', ['id' => $questionid], '*', MUST_EXIST);
        $this->assertSame('multianswer', $question->qtype);
        $this->assertSame(4, $DB->count_records('question', ['parent' => $questionid]));
        $hint = $DB->get_record('question_hints', ['questionid' => $questionid], '*', MUST_EXIST);
        $this->assertEquals(1, $hint->shownumcorrect);
        $this->assertEquals(1, $hint->clearwrong);
        $this->assertSame(self::TEXT, worksheet::decode($manager->get_block($blockid)->content)['html']);
        $this->assertArrayHasKey($blockid, $manager->get_question_blocks($pageid));
        $this->assertSame(
            get_string('worksheet:questioncategory', 'mod_learningunit'),
            worksheet::get_question_category($context)->name
        );

        worksheet::save($manager, $context, $course, $blockid, ['html' => self::TEXT], 'Worksheet: test');
        $this->assertEquals($questionid, $references->get_questionid($blockid));

        worksheet::save(
            $manager,
            $context,
            $course,
            $blockid,
            ['html' => '<p>Water boils at [[#100]] °C.</p>'],
            'Worksheet: test'
        );
        $newquestionid = $references->get_questionid($blockid);
        $this->assertNotEquals($questionid, $newquestionid);
        $this->assertFalse($DB->record_exists('question', ['id' => $questionid]));

        $this->expectException(\moodle_exception::class);
        worksheet::save($manager, $context, $course, $blockid, ['html' => '<p>[[#abc]]</p>'], 'Worksheet: test');
    }

    /**
     * A worksheet keeps its text and its question in the export of the unit.
     */
    public function test_package_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Worksheet');
        $blockid = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $blockid, ['html' => self::TEXT], 'Worksheet: test');

        $zipfile = package::export($unit, $context, $course);
        $target = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $targetcontext = \context_module::instance($target->cmid);
        package::import($zipfile, $target, $targetcontext, $course, false);

        $targetmanager = new content_manager($target, $targetcontext);
        $blocks = array_values($targetmanager->get_all_question_blocks());
        $this->assertCount(1, $blocks);
        $this->assertSame(block_types::WORKSHEET, $blocks[0]->type);
        $this->assertSame(self::TEXT, worksheet::decode($blocks[0]->content)['html']);
        $this->assertNotNull((new question_blocks($targetcontext))->get_questionid((int) $blocks[0]->id));
    }

    /**
     * A question used in an attempt is only hidden when the worksheet changes, and the attempt can still be loaded.
     */
    public function test_used_question_is_hidden_not_deleted(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/learningunit/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Worksheet');
        $blockid = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $blockid, ['html' => self::TEXT], 'Worksheet: test');
        $oldquestionid = (new question_blocks($context))->get_questionid($blockid);

        $attemptmanager = new attempt_manager($unit, $context);
        $attempt = $attemptmanager->get_or_create_attempt((int) $student->id);
        $quba = $attemptmanager->load_usage($attempt);
        $attemptmanager->ensure_slots($attempt, $quba, $manager->get_question_blocks($pageid));
        $this->assertTrue(mod_learningunit_questions_in_use([$oldquestionid]));

        worksheet::save(
            $manager,
            $context,
            $course,
            $blockid,
            ['html' => '<p>Water boils at [[#100]] °C.</p>'],
            'Worksheet: test'
        );
        $this->assertTrue($DB->record_exists('question', ['id' => $oldquestionid]));
        $this->assertSame('hidden', $DB->get_field('question_versions', 'status', ['questionid' => $oldquestionid]));

        $attempt = $attemptmanager->get_attempt((int) $student->id);
        $uniqueid = $attempt->uniqueid;
        $quba = $attemptmanager->load_usage($attempt);
        $this->assertEquals($uniqueid, $attempt->uniqueid);

        // The learner now gets the changed worksheet in a new slot.
        $newquestionid = (new question_blocks($context))->get_questionid($blockid);
        $slots = $attemptmanager->ensure_slots($attempt, $quba, $manager->get_question_blocks($pageid));
        $this->assertSame(2, $slots[$blockid]);
        $this->assertEquals($newquestionid, $quba->get_question($slots[$blockid])->id);
        $this->assertStringContainsString('Water boils', $quba->get_question($slots[$blockid])->questiontext);
    }

    /**
     * An attempt whose question was deleted by an older version is started again instead of failing.
     */
    public function test_attempt_with_deleted_question_is_restarted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Worksheet');
        $blockid = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $blockid, ['html' => self::TEXT], 'Worksheet: test');

        $attemptmanager = new attempt_manager($unit, $context);
        $attempt = $attemptmanager->get_or_create_attempt((int) $student->id);
        $quba = $attemptmanager->load_usage($attempt);
        $attemptmanager->ensure_slots($attempt, $quba, $manager->get_question_blocks($pageid));
        $olduniqueid = $attempt->uniqueid;

        // Simulate the old behaviour: the used question is removed from the database.
        $questionid = (new question_blocks($context))->get_questionid($blockid);
        $DB->delete_records('question', ['parent' => $questionid]);
        $DB->delete_records('question', ['id' => $questionid]);

        $attempt = $attemptmanager->get_attempt((int) $student->id);
        $quba = $attemptmanager->load_usage($attempt);
        $this->assertNotEquals($olduniqueid, $attempt->uniqueid);
        $this->assertSame(0, $quba->question_count());
    }

    /**
     * Case, typical mistakes with feedback, numbers with wrong answers and drop-down feedback.
     */
    public function test_feedback_and_case(): void {
        $cloze = worksheet::to_cloze('<p>[[!Berlin]] [[Paris|~Lyon # Second largest city|~* # Sorry]] '
            . '[[#40|~4 # That would be mm|~* # No]] [[Berlin # No|*Paris # Right!|Rome]]</p>');
        $this->assertSame([], $cloze['errors']);
        $this->assertStringContainsString('{1:SHORTANSWER_C:=Berlin}', $cloze['text']);
        $this->assertStringContainsString('{1:SHORTANSWER:=Paris~%0%Lyon#Second largest city~%0%*#Sorry}', $cloze['text']);
        $this->assertStringContainsString('{1:NUMERICAL:=40:0~%0%4:0#That would be mm~%0%*#No}', $cloze['text']);
        $this->assertStringContainsString('{1:MULTICHOICE:Berlin#No~=Paris#Right!~Rome}', $cloze['text']);

        $this->assertSame(
            ['worksheet:nocorrect', 'worksheet:invalidchars', 'worksheet:invalidchoice'],
            array_column(worksheet::to_cloze('<p>[[~Lyon]] [[a*b]] [[*a|~b]]</p>')['errors'], 1)
        );
    }

    /**
     * Word bank worksheets accept only single words and become drag and drop into text questions.
     */
    public function test_wordbank(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $html = '<p>The [[sun]] is a [[star]], not a [[star]]ling.</p>';
        $this->assertSame([], worksheet::validate($html, worksheet::MODE_WORDBANK));
        $this->assertCount(2, worksheet::validate('<p>[[a|b]] [[#4]]</p>', worksheet::MODE_WORDBANK));

        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Word bank');
        $blockid = $manager->add_block($pageid, block_types::WORKSHEET);
        $sheet = ['html' => $html, 'mode' => worksheet::MODE_WORDBANK, 'distractors' => ['planet', 'sun', 'a|b']];
        worksheet::save($manager, $context, $course, $blockid, $sheet, 'Word bank');

        $stored = worksheet::decode($manager->get_block($blockid)->content);
        $this->assertSame(worksheet::MODE_WORDBANK, $stored['mode']);
        $this->assertSame(['planet', 'sun'], $stored['distractors']);
        $questionid = (new question_blocks($context))->get_questionid($blockid);
        $question = $DB->get_record('question', ['id' => $questionid], '*', MUST_EXIST);
        $this->assertSame('ddwtos', $question->qtype);
        $this->assertStringContainsString('The [[1]] is a [[2]], not a [[2]]ling.', $question->questiontext);
        $this->assertSame(3, $DB->count_records('question_answers', ['question' => $questionid]));
        $this->assertStringContainsString('planet', worksheet::print_html($manager->get_block($blockid)->content, $context, false));
    }

    /**
     * The print view shows gaps or the solution; texts of older versions are read as worksheets.
     */
    public function test_print_and_old_content(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $content = worksheet::encode('<p>Capital: [[Berlin|*Paris|Rome]], boils at [[#100]] °C.</p>', worksheet::MODE_TYPE, []);

        $blank = worksheet::print_html($content, $context, false);
        $this->assertStringContainsString('☐ Paris', $blank);
        $this->assertStringContainsString('mod-learningunit-print-blank', $blank);
        $this->assertStringNotContainsString('[[', $blank);

        $solution = worksheet::print_html($content, $context, true);
        $this->assertStringContainsString('>Paris<', $solution);
        $this->assertStringContainsString('>100<', $solution);

        $old = worksheet::decode('<p>Old [[text]]</p>');
        $this->assertSame(['html' => '<p>Old [[text]]</p>', 'mode' => worksheet::MODE_TYPE, 'distractors' => []], $old);
        $this->assertSame(1, worksheet::count_fields('<p>Old [[text]]</p>'));
    }

    /**
     * The AI prompt for worksheets explains the field syntax and keeps the request delimited.
     */
    public function test_worksheet_prompt(): void {
        $prompt = \mod_learningunit\local\ai_assistant::build_worksheet_prompt(
            'Photosynthesis',
            'short',
            'Year 6',
            '',
            '<p>Plants need [[light]].</p>',
            true
        );
        $this->assertStringContainsString('exactly one single word', $prompt);
        $this->assertStringContainsString("<existing_text>\n<p>Plants need [[light]].</p>\n</existing_text>", $prompt);
        $this->assertStringEndsWith("<teacher_request>\nPhotosynthesis\n</teacher_request>", $prompt);
        $this->assertStringContainsString(\mod_learningunit\local\ai_assistant::DISTRACTOR_MARKER, $prompt);
    }

    /**
     * Wrong words of the AI go to the word bank; a word list added to the text is removed.
     */
    public function test_split_worksheet(): void {
        $html = '<h4>Owls</h4><p>The [[owl]] hunts [[mice]].</p><h4>Wortbank</h4><ul><li>owl</li><li>mice</li></ul>'
            . '<p><strong>DISTRACTORS:</strong> fox, <em>birds</em>; trees</p>';
        [$text, $words] = \mod_learningunit\local\ai_assistant::split_worksheet($html);
        $this->assertSame('<h4>Owls</h4><p>The [[owl]] hunts [[mice]].</p>', $text);
        $this->assertSame(['fox', 'birds', 'trees'], $words);

        [$text, $words] = \mod_learningunit\local\ai_assistant::split_worksheet('<p>A [[b]].</p><ul><li>c</li></ul>');
        $this->assertSame('<p>A [[b]].</p><ul><li>c</li></ul>', $text);
        $this->assertSame([], $words);
    }
}
