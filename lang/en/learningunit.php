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

/**
 * English strings for mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addblock'] = 'Add block:';
$string['addpage'] = 'Add page';
$string['allpagesviewed'] = 'All pages viewed';
$string['blockcontent'] = 'Content';
$string['blocktype_note'] = 'Note';
$string['blocktype_note_help'] = 'A highlighted box for a key statement learners should remember, for example a rule or a formula.';
$string['blocktype_question'] = 'Question';
$string['blocktype_question_help'] = 'A question from the question bank of this learning unit. Learners answer it on the page, check their answer and get feedback right away; with a wrong answer they can try again. Create questions with the link "Open question bank".';
$string['blocktype_text'] = 'Text';
$string['blocktype_text_help'] = 'Explanatory text. You can format it and add pictures, links and media with the editor.';
$string['cannotattempt'] = 'You can see this question but not answer it.';
$string['completionallpages'] = 'View all pages';
$string['completionallpages_help'] = 'The activity is complete when the learner has opened every page of the learning unit at least once.';
$string['completiondetail:allpages'] = 'View all pages';
$string['confirmdeleteblock'] = 'Do you really want to delete this block? Files in the block are deleted as well.';
$string['confirmdeletepage'] = 'Do you really want to delete the page "{$a}" with all its blocks? The progress of learners on this page is deleted as well.';
$string['deleted'] = 'Deleted.';
$string['deletepage'] = 'Delete page';
$string['editunit'] = 'Edit learning unit';
$string['error:blocknotfound'] = 'This block does not exist in this learning unit.';
$string['error:invalidblocktype'] = 'Unknown block type.';
$string['error:negativegrade'] = 'The maximum grade must not be negative.';
$string['error:pagenotfound'] = 'This page does not exist in this learning unit.';
$string['error:questionnotavailable'] = 'This question is not in the question bank of this learning unit.';
$string['eventcontentupdated'] = 'Learning unit content updated';
$string['filearea_block'] = 'Block content';
$string['learningunit:addinstance'] = 'Add a new learning unit';
$string['learningunit:attempt'] = 'Answer the questions of a learning unit';
$string['learningunit:manage'] = 'Edit the pages and blocks of a learning unit';
$string['learningunit:view'] = 'View a learning unit';
$string['maximumgrade'] = 'Maximum grade';
$string['maximumgrade_help'] = 'The points learners can achieve in the gradebook. The grade is calculated from the marks of all questions of the learning unit. Enter 0 if the learning unit should not be graded.';
$string['modulename'] = 'Learning unit';
$string['modulename_help'] = 'A learning unit is a self-contained sequence of pages. Each page consists of blocks: text, notes and questions from the question bank of the unit; images and videos follow in a later version. Learners work through the pages one after the other, check their answers right away and see their progress.';
$string['modulenameplural'] = 'Learning units';
$string['movedown'] = 'Move down';
$string['moveup'] = 'Move up';
$string['nextlocked'] = 'Answer the questions of this page first.';
$string['nextpage'] = 'Next page';
$string['nopagesyet'] = 'This learning unit has no pages yet.';
$string['noquestionchosen'] = 'No question chosen';
$string['noquestionsinbank'] = 'The question bank of this learning unit has no questions yet. Create questions in the question bank first, then add the question block.';
$string['notelabel'] = 'Remember:';
$string['openquestionbank'] = 'Open question bank';
$string['pageempty'] = 'This page has no content yet.';
$string['pagenavigation'] = 'Page navigation';
$string['pagenumber'] = 'Page {$a}';
$string['pageof'] = 'Page {$a->number} of {$a->count}';
$string['pagetitle'] = 'Page title';
$string['pagetitle_help'] = 'The title is shown above the page and in the editor overview.';
$string['pluginadministration'] = 'Learning unit administration';
$string['pluginname'] = 'Learning unit';
$string['preview'] = 'Preview';
$string['previewunit'] = 'Preview as learner';
$string['previouspage'] = 'Previous page';
$string['privacy:metadata:core_question'] = 'The learning unit stores the answers to its questions with the question engine.';
$string['privacy:metadata:learningunit_attempt'] = 'The attempt of a user at the questions of a learning unit.';
$string['privacy:metadata:learningunit_attempt:sumgrades'] = 'The marks achieved.';
$string['privacy:metadata:learningunit_attempt:timecreated'] = 'The time the attempt was started.';
$string['privacy:metadata:learningunit_attempt:timemodified'] = 'The time of the last answer.';
$string['privacy:metadata:learningunit_attempt:userid'] = 'The user of the attempt.';
$string['privacy:metadata:learningunit_progress'] = 'Which pages of a learning unit a user has viewed.';
$string['privacy:metadata:learningunit_progress:pageid'] = 'The page that was viewed.';
$string['privacy:metadata:learningunit_progress:timeviewed'] = 'The time the page was first viewed.';
$string['privacy:metadata:learningunit_progress:userid'] = 'The user who viewed the page.';
$string['privacy:path:attempt'] = 'Questions';
$string['privacy:path:progress'] = 'Progress';
$string['progress'] = 'Progress';
$string['progressviewed'] = '{$a->viewed} of {$a->count} pages viewed';
$string['question'] = 'Question';
$string['questionbank'] = 'Question bank';
$string['questionsettings'] = 'Questions';
$string['renamepage'] = 'Rename page';
$string['requireanswered'] = 'Next page only after answering the questions';
$string['requireanswered_help'] = 'If enabled, learners can only go to the next page when every question on the current page is finished, that is answered correctly or with no tries left.';
$string['resetprogress'] = 'Delete the progress and answers of all learners';
$string['resetprogress_help'] = 'Deletes which pages learners have viewed, their answers to the questions and their grades.';
