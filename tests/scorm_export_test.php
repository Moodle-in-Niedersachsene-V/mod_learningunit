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

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\media_block;
use mod_learningunit\local\page_rules;
use mod_learningunit\local\scorm_export;
use mod_learningunit\local\worksheet;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the SCORM 1.2 export.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(scorm_export::class)]
final class scorm_export_test extends \advanced_testcase {
    /**
     * The package contains manifest, page, player, pictures and the supported questions.
     */
    public function test_export(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id, 'name' => 'Plants']);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => $context->id]);

        $first = $manager->add_page('Entry test');
        $qtypes = [
            ['truefalse', null],
            ['multichoice', 'one_of_four'],
            ['shortanswer', null],
            ['numerical', null],
            ['match', null],
            ['essay', null],
        ];
        foreach ($qtypes as [$qtype, $which]) {
            $question = $questiongenerator->create_question($qtype, $which, ['category' => $category->id]);
            $entryid = (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $question->id]);
            $blockid = $manager->add_block($first, block_types::QUESTION);
            $manager->set_block_question($blockid, $entryid);
        }

        $second = $manager->add_page('Basics');
        $text = $manager->add_block($second, block_types::NOTE);
        $manager->update_block($text, '<p>Leaves <img src="@@PLUGINFILE@@/leaf.png" alt="leaf"></p>', FORMAT_HTML);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => $text,
            'filepath' => '/',
            'filename' => 'leaf.png',
            'userid' => $USER->id,
        ], 'png');
        $video = $manager->add_block($second, block_types::VIDEO);
        $manager->update_block(
            $video,
            media_block::encode(block_types::VIDEO, ['url' => 'https://tube.example.org/w/abc123', 'title' => 'Film']),
            FORMAT_PLAIN
        );
        $third = $manager->add_page('Advanced');
        $manager->set_page_rule($first, $first, 80, $third, page_rules::NEXT);

        $export = new scorm_export($unit, $context, $course);
        $zipfile = $export->export();
        $this->assertSame('Plants_SCORM.zip', $export->filename());
        $this->assertSame(['Essay'], $export->get_unsupported_qtypes());

        $dir = make_request_directory();
        get_file_packer('application/zip')->extract_to_pathname($zipfile, $dir);
        foreach (['imsmanifest.xml', 'index.html', 'player.js', 'player.css', 'flashcards.js', 'files/b7/leaf.png'] as $path) {
            $this->assertFileExists($dir . '/' . $path);
        }
        $manifest = file_get_contents($dir . '/imsmanifest.xml');
        $this->assertStringContainsString('<schemaversion>1.2</schemaversion>', $manifest);
        $this->assertStringContainsString('adlcp:scormtype="sco"', $manifest);
        $this->assertStringContainsString('href="files/b7/leaf.png"', $manifest);

        $html = file_get_contents($dir . '/index.html');
        $this->assertStringContainsString('src="files/b7/leaf.png"', $html);
        $this->assertStringContainsString('https://tube.example.org/videos/embed/abc123', $html);
        $this->assertMatchesRegularExpression('#<script type="application/json" id="lu-data">(.*?)</script>#s', $html);
        preg_match('#<script type="application/json" id="lu-data">(.*?)</script>#s', $html, $matches);
        $data = json_decode($matches[1], true);
        $this->assertSame('guided', $data['navigation']);
        $this->assertCount(3, $data['pages']);
        $this->assertSame(['source' => 'p1', 'threshold' => 80, 'pass' => 'p3', 'fail' => 'next'], $data['pages'][0]['rule']);
        $this->assertSame(
            ['truefalse', 'multichoice', 'shortanswer', 'numerical', 'match'],
            array_column(array_values($data['questions']), 'type')
        );
        $this->assertCount(5, $data['pages'][0]['questions']);
        $this->assertStringContainsString('lu-unsupported', $html);
        // Block wrappers carry the type with its own prefix; only the question boxes have the class lu-question.
        $this->assertStringContainsString('lu-type-question', $html);
        $this->assertSame(5, substr_count($html, 'class="lu-question"'));
    }

    /**
     * Worksheets (cloze and word bank) are exported with one entry per field.
     */
    public function test_worksheets(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Sheets');
        $cloze = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $cloze, [
            'html' => '<p>[[!Vogel]] [[Nacht|~* # Owls]] [[#40]] [[Berlin|*Paris|Rom]]</p>',
        ], 'Cloze');
        $bank = $manager->add_block($pageid, block_types::WORKSHEET);
        worksheet::save($manager, $context, $course, $bank, [
            'html' => '<p>The [[sun]] is a [[star]].</p>',
            'mode' => worksheet::MODE_WORDBANK,
            'distractors' => ['planet'],
        ], 'Bank');

        $export = new scorm_export($unit, $context, $course);
        $zipfile = $export->export();
        $this->assertSame([], $export->get_unsupported_qtypes());
        $dir = make_request_directory();
        get_file_packer('application/zip')->extract_to_pathname($zipfile, $dir);
        preg_match('#<script type="application/json" id="lu-data">(.*?)</script>#s', file_get_contents($dir . '/index.html'), $m);
        $questions = array_values(json_decode($m[1], true)['questions']);
        $this->assertSame(['multianswer', 'ddwtos'], array_column($questions, 'type'));

        [$clozedata, $bankdata] = $questions;
        $this->assertSame(4, substr_count($clozedata['text'], '[[LUGAP_'));
        $this->assertSame(['text', 'text', 'number', 'select'], array_column($clozedata['gaps'], 'kind'));
        $this->assertTrue($clozedata['gaps'][0]['usecase']);
        $this->assertStringContainsString('Owls', implode(' ', array_column($clozedata['gaps'][1]['answers'], 'feedback')));
        $number = $clozedata['gaps'][2]['answers'][0];
        // Moodle widens an exact number by a tiny tolerance.
        $this->assertEqualsWithDelta(40.0, (float) $number['min'], 0.001);
        $this->assertEqualsWithDelta(40.0, (float) $number['max'], 0.001);
        $this->assertSame(['Berlin', 'Paris', 'Rom'], array_column($clozedata['gaps'][3]['answers'], 'text'));

        $this->assertSame(2, substr_count($bankdata['text'], '[[LUGAP_'));
        $words = array_column($bankdata['words'], 'text');
        $this->assertEqualsCanonicalizing(['sun', 'star', 'planet'], $words);
        $this->assertSame('sun', $words[$bankdata['gaps'][0]['right']]);
        $this->assertSame('star', $words[$bankdata['gaps'][1]['right']]);
    }

    /**
     * PeerTube and YouTube links become embed addresses; other links stay links.
     */
    public function test_embed_url(): void {
        $this->assertSame('https://tube.example.org/videos/embed/abc', scorm_export::embed_url('https://tube.example.org/w/abc'));
        $this->assertSame(
            'https://tube.example.org/videos/embed/abc',
            scorm_export::embed_url('https://tube.example.org/videos/watch/abc')
        );
        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            scorm_export::embed_url('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        );
        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
            scorm_export::embed_url('https://youtu.be/dQw4w9WgXcQ')
        );
        $this->assertNull(scorm_export::embed_url('https://example.org/video.mp4'));
    }
}
