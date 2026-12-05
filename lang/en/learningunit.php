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
$string['ai:acceptedanswers'] = 'Accepted answers: {$a}';
$string['ai:aspectratio'] = 'Format';
$string['ai:audience'] = 'Target group';
$string['ai:audience_help'] = 'Optional, for example "Year 6" or "Vocational school, nursing". The AI adapts language and difficulty.';
$string['ai:correctanswer'] = 'Correct answer: {$a}';
$string['ai:createdraft'] = 'Create draft';
$string['ai:createimage'] = 'Create picture';
$string['ai:createimagebutton'] = 'Create picture with AI';
$string['ai:createimagebutton_help'] = 'Describe a picture and let the AI create it. You see the picture first and decide whether to use it. AI pictures are free of rights (CC0) and always show the label "AI-generated". Changes in this form that are not saved yet get lost.';
$string['ai:createquestions'] = 'Create questions';
$string['ai:createsvg'] = 'Draw graphic';
$string['ai:createsvgbutton'] = 'Graphic with AI (SVG)';
$string['ai:createsvgbutton_help'] = 'The AI draws a graphic as SVG code, for example a labelled diagram, a cycle, a timeline or a simple illustration. Labels are sharp and spelled correctly. This works with every AI provider that can generate text, including Claude. Photos or paintings are not possible this way. The code is cleaned before use: scripts, links and external content are removed. Like all AI pictures, the graphic is free of rights (CC0) and labelled "AI-generated". Changes in this form that are not saved yet get lost.';
$string['ai:defaulthint'] = 'Read the text on this page again.';
$string['ai:distractors'] = 'Distractors: {$a}';
$string['ai:draftbutton'] = 'Draft with AI';
$string['ai:draftbutton_help'] = 'Let the AI write a draft for this block or revise its text. The draft is put into the editor; it is only saved when you save the block. Check facts and wording before saving. Changes in this form that are not saved yet get lost.';
$string['ai:draftinserted'] = 'The AI draft has been put into the editor. Please check it carefully; it is only saved when you click "Save changes".';
$string['ai:emptyrequest'] = 'Please describe what the AI should do.';
$string['ai:error'] = 'The AI could not process the request: {$a}';
$string['ai:feedback'] = 'Feedback';
$string['ai:flashcardscount'] = 'Number of new cards';
$string['ai:flashcardskeep'] = 'Keep existing cards';
$string['ai:flashcardskeep_help'] = 'The new cards are added to the existing ones; the AI gets the fronts so that it does not repeat a card. Without the tick the new cards replace the list in the form.';
$string['ai:flashcardsrequest'] = 'What should the cards be about?';
$string['ai:flashcardsrequest_help'] = 'Describe topic and kind of cards, for example: terms of photosynthesis with a short explanation, or: English–German vocabulary about school. The AI creates lines of the form front ; back. You check the cards in the form before you save.';
$string['ai:generated'] = 'AI-generated';
$string['ai:hint'] = 'Hint';
$string['ai:imageattribution'] = 'AI-generated, free of rights (CC0)';
$string['ai:imageheading'] = 'Create picture with AI';
$string['ai:imageinserted'] = 'The AI picture has been put into the form. Please check the alternative text; the picture is only saved when you click "Save changes".';
$string['ai:imagelicenceinfo'] = 'Pictures created with AI are free of rights (CC0, public domain). They always show the label "AI-generated" in the learning unit and in the SCORM package. Do not describe real persons.';
$string['ai:imagepreview'] = 'AI picture: preview';
$string['ai:imagerequest'] = 'Description of the picture';
$string['ai:imagerequest_help'] = 'Describe what the picture should show, for example "A friendly owl with glasses sits on a pile of maths books, drawn in a colourful comic style". Do not ask for pictures of real persons and do not ask for text inside the picture.';
$string['ai:imageunavailableadmin'] = 'Note for administrators: "Create picture with AI" is not offered. Reason: {$a}';
$string['ai:importselected'] = 'Add selected questions';
$string['ai:invalidflashcards'] = 'The AI did not return usable cards. Please rephrase the request and try again.';
$string['ai:invalidquestions'] = 'The answer of the AI contained no usable questions. Please try again, for example with fewer questions.';
$string['ai:invalidsvg'] = 'The answer of the AI contained no usable SVG graphic. Please try again, for example with a simpler description.';
$string['ai:invalidtext'] = 'The answer of the AI contained no usable text. Please try again.';
$string['ai:invalidworksheet'] = 'The AI did not create valid fields: {$a} Please try again or correct the fields yourself.';
$string['ai:keepbroken'] = 'Add broken STACK questions to the page as well';
$string['ai:keepbroken_help'] = 'STACK checks every question with the computer algebra system Maxima. If Maxima is not available on this site, every STACK question is marked as broken. With this option the questions are added to the page anyway, for example to export the learning unit to a site with Maxima. On export the mark is removed; the target site checks the questions again. Learners cannot answer broken questions.';
$string['ai:length'] = 'Length';
$string['ai:length_long'] = 'Long (about 400 words)';
$string['ai:length_medium'] = 'Medium (about 200 words)';
$string['ai:length_short'] = 'Short (about 80 words)';
$string['ai:newimage'] = 'Create another picture';
$string['ai:notinstalled'] = 'AI support is not installed on this site (plugin aiplacement_aiauthoring).';
$string['ai:notypes'] = 'Please choose at least one question type.';
$string['ai:numericalanswer'] = 'Correct answer: {$a->answer} (tolerance ± {$a->tolerance})';
$string['ai:privacynote'] = 'Your request is sent to an external AI provider. Do not enter personal data of learners.';
$string['ai:questioncategory'] = 'AI questions';
$string['ai:questioncount'] = 'Number of questions';
$string['ai:questionfailed'] = 'Problem with the question "{$a->name}": {$a->reason}';
$string['ai:questionsadded'] = '{$a} question(s) added to the question bank of the unit and to the page.';
$string['ai:questionsbutton'] = 'Questions with AI';
$string['ai:questionsbutton_help'] = 'Let the AI suggest practice questions for this page. You see all questions first and choose which ones are used. They are stored in the category "AI questions" of the question bank of this unit, where you can edit them like any other question, and added to the end of the page as question blocks.';
$string['ai:questionsheading'] = 'Create questions with AI';
$string['ai:questionsrequest'] = 'Topic and wishes';
$string['ai:questionsrequest_help'] = 'For example "Questions on the parts of a plant, simple language". With "Use the content of this page" the AI bases the questions on the texts of the page.';
$string['ai:questiontypes'] = 'Question types';
$string['ai:questiontypes_help'] = 'The AI only creates questions of the chosen types. Only question types installed on this site are offered. Add-on types: All-or-nothing multiple choice (qtype_multichoiceset), MTF (qtype_mtf), Matrix/Kprim (qtype_matrix), Drag-and-drop matching (qtype_ddmatch), Gap fill (qtype_gapfill). STACK questions get up to four inputs, up to three response trees with nodes for typical mistakes and question tests; STACK checks them on import. Ask for few STACK questions at a time, because they are long. Types with manual grading or their own syntax (for example free text, Formulas, CodeRunner) are not offered. In the SCORM export the types multiple choice, true/false, short answer, numerical, matching, gap fill (qtype_gapfill) and drag and drop into text are supported.';
$string['ai:ratio_landscape'] = 'Landscape';
$string['ai:ratio_portrait'] = 'Portrait';
$string['ai:ratio_square'] = 'Square';
$string['ai:requesttoolong'] = 'The request is too long (at most {$a} characters).';
$string['ai:reviewheading'] = 'Check the AI questions';
$string['ai:reviewinfo'] = 'Please check every question carefully: facts, correct answers and wording. Only the selected questions are added.';
$string['ai:revise'] = 'Revise the current text of the block';
$string['ai:revise_help'] = 'If checked, the AI gets the current text of this block and revises it according to your request, for example "simplify" or "add an example". Otherwise it writes a new text.';
$string['ai:stackbroken'] = '{$a} STACK question(s) reported errors when they were checked (for example in the Maxima code). They were saved as "broken" in the category "AI questions" of the question bank, but not added to the page. Please check them there.';
$string['ai:stackcheck'] = 'STACK checks the question when it is imported. A question with errors is saved as "broken" and not added to the page.';
$string['ai:stackinput'] = 'Input {$a->name} ({$a->type}), model answer: {$a->answer}';
$string['ai:stacktests'] = 'Question tests: {$a} (run them in the question bank with "STACK question tests")';
$string['ai:stackvariables'] = 'Question variables (Maxima, model answer ta1):';
$string['ai:svgheading'] = 'Draw graphic with AI (SVG)';
$string['ai:svgrequest'] = 'What should the graphic show?';
$string['ai:svgrequest_help'] = 'For example "Water cycle with the labels evaporation, condensation, precipitation and runoff" or "Timeline of the Middle Ages with five important dates". Name the labels you want. Simple diagrams and drawings work best.';
$string['ai:takequestion'] = 'Use question {$a}';
$string['ai:textheading'] = 'Draft with AI: {$a}';
$string['ai:textrequest'] = 'What should the text be about?';
$string['ai:textrequest_help'] = 'Describe topic, purpose and style, for example "Explain photosynthesis in simple words with an everyday example".';
$string['ai:truncated'] = 'The answer of the AI was cut off because it was too long. Please ask for a shorter text or fewer questions.';
$string['ai:useimage'] = 'Use this picture';
$string['ai:usepage'] = 'Use the content of this page';
$string['ai:usepage_help'] = 'If checked, the title and the texts of this page are sent to the AI as material, so that the result fits the page. Questions, pictures and videos are not sent.';
$string['ai:worksheetrequest'] = 'What should the worksheet practise?';
$string['ai:worksheetrequest_help'] = 'For example "Key terms of photosynthesis, about 8 fields" or "Mainly numbers and units". If the worksheet already has a text, the AI puts the fields into it; otherwise it writes a new text.';
$string['ai:worksheetrevise'] = 'Put the fields into the current text';
$string['ai:worksheetrevise_help'] = 'If checked, the AI keeps the current text of the worksheet and only sets or improves the fields. Otherwise it writes a new text.';
$string['ai:worksheetsimple'] = 'Only single words (for the word bank)';
$string['ai:worksheetsimple_help'] = 'If checked, the AI only creates fields with one word each, without variants, numbers, lists or feedback. Use this for worksheets in the mode "Drag words from a word bank".';
$string['allpagesviewed'] = 'All pages viewed';
$string['alttext'] = 'Alternative text';
$string['alttext_help'] = 'Describe briefly what the picture shows and why it matters here. Screen readers read this text aloud, and it is shown if the picture cannot be loaded.';
$string['applysettings'] = 'Take over the navigation settings of the package';
$string['applysettings_help'] = 'If ticked, the settings "Navigation" and "Next page only after answering" of the exported unit are used for this unit. Name, description, grade and completion stay as they are.';
$string['attribution'] = 'Source and licence';
$string['attribution_help'] = 'Leave empty to show the author and licence stored with the file (for example from the upload dialogue). For pictures from the image pool (direct link with the URL downloader) and from Wikimedia Commons, title, author and licence are fetched from there when you save and entered here, with links to the licence and the source page. Enter a text yourself only if the information is missing or wrong, for example "Photo: Jane Doe, CC BY 4.0". Without a known licence nothing is shown below the picture.';
$string['attributionauthor'] = 'Picture: {$a}';
$string['attributionauthorlicense'] = 'Picture: {$a->author}, licence: {$a->license}';
$string['attributionimagepool'] = '"{$a->title}" by {$a->author}, licence: {$a->license}, {$a->source}';
$string['attributionimagepoolnoauthor'] = '"{$a->title}", licence: {$a->license}, {$a->source}';
$string['attributionlicense'] = 'Licence: {$a}';
$string['attributionwikimedia'] = '{$a->author}, {$a->license}, via Wikimedia Commons';
$string['attributionwikimedianoauthor'] = '{$a->license}, via Wikimedia Commons';
$string['blockcontent'] = 'Content';
$string['blocktype_flashcards'] = 'Flashcards';
$string['blocktype_flashcards_help'] = 'Cards with a front and a back. Learners read the front, think of the answer and turn the card over. Then they say whether they knew the answer. Cards they did not know come again at the end of the round. Nothing is stored or graded.';
$string['blocktype_image'] = 'Image';
$string['blocktype_image_help'] = 'One picture with alternative text, an optional caption and its source. You can upload it or choose it from the repositories of this site, for example the image pool or Wikimedia Commons.';
$string['blocktype_note'] = 'Note';
$string['blocktype_note_help'] = 'A highlighted box for a key statement learners should remember, for example a rule or a formula.';
$string['blocktype_question'] = 'Question';
$string['blocktype_question_help'] = 'A question from the question bank of this learning unit. Learners answer it on the page, check their answer and get feedback right away; with a wrong answer they can try again. Create questions with the link "Open question bank".';
$string['blocktype_text'] = 'Text';
$string['blocktype_text_help'] = 'Explanatory text. You can format it and add pictures, links and media with the editor.';
$string['blocktype_video'] = 'Video';
$string['blocktype_video_help'] = 'A video link. Choose a video with the file picker, for example from PeerTube, or paste a link. The media players of this site show it as a player; otherwise learners see a link.';
$string['blocktype_worksheet'] = 'Worksheet';
$string['blocktype_worksheet_help'] = 'Write a text and mark fields that learners fill in with double square brackets:

* [[answer]] – text field; variants with a vertical bar: [[colour|color]]
* [[!Berlin]] – upper and lower case must be correct
* [[Paris|~Lyon # second largest city|~* # Sorry, wrong]] – ~ marks a typical mistake with its own feedback, ~* stands for every other answer
* [[#40]] or [[#3,5±0,1]] – number, optionally with tolerance; units go after the field
* [[Berlin|*Paris # Right!|Rome]] – drop-down list; the star marks the correct option, # starts the feedback

The fields are checked like a question: learners get feedback, the worksheet counts for the grade and for the rules of the unit. In the background it is saved as a question in the category "Worksheets" of the question bank of this unit. Tables are possible; pictures go into an image block next to it.';
$string['blockwidth'] = 'Width';
$string['blockwidth_help'] = 'How much of the page width the block uses. Blocks follow each other in rows: two blocks with half width stand side by side, a block with two thirds next to one with one third. When a row is full, the next block starts a new row. On small screens such as phones every block uses the full width.';
$string['cannotattempt'] = 'You can see this question but not answer it.';
$string['caption'] = 'Caption';
$string['caption_help'] = 'Optional text shown below the picture or video.';
$string['completionallpages'] = 'View all pages';
$string['completionallpages_help'] = 'The activity is complete when the learner has opened every page of the learning unit at least once. If page rules let learners skip pages, use "Reach the end of the unit" instead.';
$string['completiondetail:allpages'] = 'View all pages';
$string['completiondetail:end'] = 'Reach the end of the unit';
$string['completionend'] = 'Reach the end of the unit';
$string['completionend_help'] = 'The activity is complete when the learner has reached the end of the unit: the last page, or a page whose rule leads to the end, has been viewed (with free navigation: the last page has been viewed). Pages skipped by a rule do not have to be viewed.';
$string['confirmdeleteblock'] = 'Do you really want to delete this block? Files in the block are deleted as well.';
$string['confirmdeletepage'] = 'Do you really want to delete the page "{$a}" with all its blocks? The progress of learners on this page is deleted as well.';
$string['copyquestions'] = 'Copy questions to the course question bank';
$string['copyquestionsdone'] = '{$a->count} questions have been copied to the course question bank. <a href="{$a->url}">Open the course question bank</a>';
$string['copyquestionsinfo'] = 'All {$a->count} questions of this learning unit are copied into a new category "{$a->name}" of the chosen question bank. The copies are independent: later changes in the unit do not change them. Each copy creates new questions.';
$string['decorative'] = 'Decorative picture';
$string['decorative_help'] = 'Tick this if the picture only decorates the page and carries no information. Screen readers then skip it and no alternative text is needed.';
$string['deleted'] = 'Deleted.';
$string['deletepage'] = 'Delete page';
$string['editrule'] = 'Next-page rule';
$string['editunit'] = 'Edit learning unit';
$string['endreached'] = 'End of the unit reached';
$string['error:altrequired'] = 'Please enter an alternative text or mark the picture as decorative.';
$string['error:blocknotfound'] = 'This block does not exist in this learning unit.';
$string['error:invalidbank'] = 'Please choose one of the offered question banks.';
$string['error:invalidblocktype'] = 'Unknown block type.';
$string['error:invalidvideourl'] = 'Please enter a complete link starting with https:// or http://.';
$string['error:negativegrade'] = 'The maximum grade must not be negative.';
$string['error:packageexport'] = 'The package could not be created.';
$string['error:packageinvalid'] = 'This file is not a valid learning unit package (.lu.zip).';
$string['error:packagenewer'] = 'This package was created with a newer version of the learning unit. Please update the plugin first.';
$string['error:pagenotfound'] = 'This page does not exist in this learning unit.';
$string['error:questionexport'] = 'The questions could not be exported.';
$string['error:questionimport'] = 'The questions could not be imported: {$a}';
$string['error:questionnotavailable'] = 'This question is not in the question bank of this learning unit.';
$string['error:rulesourceafterpage'] = 'The questions that decide must be on this page or an earlier page.';
$string['error:ruletarget'] = 'Please choose a valid target.';
$string['error:rulethreshold'] = 'Please enter a value between 0 and 100.';
$string['eventcontentupdated'] = 'Learning unit content updated';
$string['exportpackage'] = 'Export (.lu.zip)';
$string['externalimages'] = 'Pictures from other servers';
$string['externalimages_help'] = 'This text shows pictures that are loaded from another website, for example after copying text from the internet. This has disadvantages: the browsers of your learners contact the other server, the picture may disappear or change, and the licence is often unclear. Better: save the picture, check its licence and insert it with an image block or by uploading it in the editor.';
$string['filearea_block'] = 'Block content';
$string['flashcards:again'] = 'Not yet';
$string['flashcards:back'] = 'Back';
$string['flashcards:cards'] = 'Cards';
$string['flashcards:cards_help'] = 'One card per line: front ; back. Example: photosynthesis ; plants use light to make sugar from water and carbon dioxide. Rows from a table (two columns separated by a tab) can be pasted directly. Each side may have at most 300 characters; formulas of the course filters are possible.';
$string['flashcards:count'] = '{$a} card(s)';
$string['flashcards:done'] = 'Done! You knew all {$a->count} cards, {$a->first} of them the first time.';
$string['flashcards:draftinserted'] = 'The cards of the AI are in the form. Check them and save the block.';
$string['flashcards:flip'] = 'Turn over';
$string['flashcards:front'] = 'Front';
$string['flashcards:hard'] = 'Only the difficult cards ({$a->count})';
$string['flashcards:hint'] = 'Think of the answer, then turn the card over.';
$string['flashcards:invalidline'] = 'Line {$a}: separate front and back with a semicolon or a tab.';
$string['flashcards:known'] = 'Knew it';
$string['flashcards:nocards'] = 'Enter at least one card.';
$string['flashcards:progress'] = 'Known: {$a->known} of {$a->count}';
$string['flashcards:restart'] = 'All cards again';
$string['flashcards:shuffle'] = 'Shuffle cards';
$string['flashcards:shuffle_help'] = 'The cards come in random order in every round. Without the tick they come in the order of the list.';
$string['flashcards:toolong'] = 'Line {$a->line}: a side may have at most {$a->max} characters.';
$string['flashcards:toomany'] = 'A block may have at most {$a} cards. Please spread the cards over several blocks.';
$string['imagefile'] = 'Picture';
$string['imagefile_help'] = 'Upload a picture or choose one from the repositories of this site, for example the image pool or Wikimedia Commons. In the upload dialogue you can enter the author and choose the licence; both are shown below the picture.';
$string['imagepoolurl'] = 'Image pool';
$string['imagepoolurl_desc'] = 'Address of the image pool (without a slash at the end). For pictures inserted with the direct link of the pool and the URL downloader, the image block fetches title, author and licence from the pool when it is saved. Leave empty to switch this off.';
$string['importcategory'] = 'Import: {$a}';
$string['importdone'] = 'Import finished: {$a->pages} pages, {$a->blocks} blocks and {$a->questions} questions have been added.';
$string['importinfo'] = 'The pages of the package are added at the end of this learning unit. Its questions are put into a new category of the question bank of this unit.';
$string['importpackage'] = 'Import (.lu.zip)';
$string['learningunit:addinstance'] = 'Add a new learning unit';
$string['learningunit:attempt'] = 'Answer the questions of a learning unit';
$string['learningunit:manage'] = 'Edit the pages and blocks of a learning unit';
$string['learningunit:view'] = 'View a learning unit';
$string['licencelink'] = 'licence';
$string['maximumgrade'] = 'Maximum grade';
$string['maximumgrade_help'] = 'The points learners can achieve in the gradebook. The grade is calculated from the marks of all questions of the learning unit. Enter 0 if the learning unit should not be graded.';
$string['modulename'] = 'Learning unit';
$string['modulename_help'] = 'A learning unit is a self-contained sequence of pages. Each page consists of blocks: text, notes, images, videos and questions from the question bank of the unit. Pages can be split into columns. Learners work through the pages one after the other, check their answers right away and see their progress.';
$string['modulenameplural'] = 'Learning units';
$string['movedown'] = 'Move down';
$string['moveup'] = 'Move up';
$string['navigationfree'] = 'Free: learners choose any page';
$string['navigationguided'] = 'Guided: page by page';
$string['navigationmode'] = 'Navigation';
$string['navigationmode_help'] = 'Guided: learners work through the unit page by page. The table of contents shows all pages; pages already viewed can be opened again, pages further ahead stay locked.

Free: every page can be opened from the table of contents, so learners choose where to start and in which order to work.

Teachers and guests can always open every page.';
$string['navigationsettings'] = 'Navigation';
$string['newcoursebank'] = 'Shared question bank of the course (will be created)';
$string['nextlocked'] = 'Answer the questions of this page first.';
$string['nextpage'] = 'Next page';
$string['nopagesyet'] = 'This learning unit has no pages yet.';
$string['noquestionchosen'] = 'No question chosen';
$string['noquestionsinbank'] = 'The question bank of this learning unit has no questions yet. Create questions in the question bank first, then add the question block.';
$string['notargetbank'] = 'There is no question bank in this course into which you may add questions.';
$string['notelabel'] = 'Remember:';
$string['openquestionbank'] = 'Open question bank';
$string['packagefile'] = 'Package (.lu.zip)';
$string['packagefile_help'] = 'A learning unit exported with "Export (.lu.zip)", for example from the Material-Hub or another Moodle site. It contains the pages, blocks, pictures, rules and questions.';
$string['pageempty'] = 'This page has no content yet.';
$string['pagelocked'] = 'Locked';
$string['pagenavigation'] = 'Page navigation';
$string['pagenotreachable'] = 'This page is not open yet. Please work through the previous pages first.';
$string['pagenumber'] = 'Page {$a}';
$string['pageof'] = 'Page {$a->number} of {$a->count}';
$string['pageskipped'] = 'Skipped';
$string['pagetitle'] = 'Page title';
$string['pagetitle_help'] = 'The title is shown above the page and in the editor overview.';
$string['pageviewed'] = 'Viewed';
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
$string['requireanswered_help'] = 'If enabled, learners can only go to the next page when every question on the current page is finished, that is answered correctly or with no tries left. Applies to guided navigation only.';
$string['resetprogress'] = 'Delete the progress and answers of all learners';
$string['resetprogress_help'] = 'Deletes which pages learners have viewed, their answers to the questions and their grades.';
$string['rule'] = 'Rule';
$string['rulefail'] = 'Otherwise continue with';
$string['rulefail_help'] = 'Where learners go if they do not reach the required marks, for example to a page with repetition or extra help.';
$string['rulenoquestions'] = 'A rule needs questions on this page or an earlier page. Add a question block first.';
$string['rulenotusable'] = 'This rule is not used at the moment: the deciding page now comes after this page or a target page no longer exists. Please check the rule.';
$string['rulepass'] = 'If reached, continue with';
$string['rulepass_help'] = 'Where learners go if they reach the required marks, for example past pages they do not need. Pages that are jumped over are marked as skipped; their questions do not count for the grade.';
$string['rulesfreenavigation'] = 'The unit uses free navigation. Rules only apply to guided navigation, so they have no effect at the moment.';
$string['rulesource'] = 'Decided by the questions on';
$string['rulesource_help'] = 'The page whose questions decide the way: this page or an earlier one. For example, an entry test on page 1 can decide on later pages which pages learners still need.

The decision is made as soon as all questions on that page are finished; until then learners cannot go on from this page.';
$string['rulesummary'] = 'Page {$a->source} at least {$a->threshold} %: {$a->pass}, otherwise: {$a->fail}';
$string['ruletargetend'] = 'End of the unit';
$string['ruletargetmissing'] = 'Page no longer exists';
$string['ruletargetnext'] = 'Next page';
$string['rulethreshold'] = 'Required marks (%)';
$string['rulethreshold_help'] = 'Share of the reachable marks of the deciding page, from 0 to 100. Example: 80 means at least 80 % of the marks.';
$string['scormcheck'] = 'Check';
$string['scormchoose'] = 'Choose …';
$string['scormcorrect'] = 'Correct.';
$string['scormdownload'] = 'Download SCORM package';
$string['scormend'] = 'End of the unit reached';
$string['scormexport'] = 'SCORM export';
$string['scormexportinfo'] = 'The SCORM 1.2 package contains all pages with table of contents, columns, pictures, videos (PeerTube and YouTube embedded, other videos as link) and page rules. It runs in any LMS that supports SCORM 1.2 and reports score and status. Questions of the types true/false, multiple choice, short answer, numerical, matching, gap fill (Gapfill), embedded answers (Cloze) and drag and drop into text are checked in the package; this includes worksheets with fields and word bank, every field is marked green or red (one try each); other question types are not included. Learners\' answers stay in the other LMS. Tip for Moodle: in the SCORM activity, hide Moodle\'s own table of contents and navigation, the package brings its own.';
$string['scormfalse'] = 'False';
$string['scormgap'] = 'Gap {$a}';
$string['scormlocked'] = 'Please answer the questions first';
$string['scormnext'] = 'Next';
$string['scormpageof'] = 'Page {$a->page} of {$a->count}';
$string['scormpartial'] = 'Partly correct.';
$string['scormprevious'] = 'Previous';
$string['scormscore'] = 'Score';
$string['scormskipped'] = 'skipped';
$string['scormtrue'] = 'True';
$string['scormunsupported'] = 'This question (type: {$a}) is not available in the SCORM package.';
$string['scormunsupportedlist'] = 'These question types cannot be exported and are left out of the SCORM package: {$a}.';
$string['scormwordbank'] = 'Word bank';
$string['scormwordbankhint'] = 'Drag a word into a gap, or click the word first and then the gap. Clicking a filled gap empties it again.';
$string['scormwrong'] = 'Not correct.';
$string['scormyouranswer'] = 'Your answer';
$string['sourcelink'] = 'source';
$string['tableofcontents'] = 'Contents';
$string['targetbank'] = 'Question bank';
$string['targetbank_help'] = 'The question banks of this course into which you may add questions. The first entry is the shared question bank that Moodle creates for every course (it contains the former course questions). Banks added by teachers as activities appear as well.';
$string['untitledpage'] = 'Page';
$string['userule'] = 'Use a rule for the next page';
$string['userule_help'] = 'With a rule the next page depends on the result of the learner. Without a rule learners continue with the next page. Rules only apply to guided navigation; with free navigation learners choose every page themselves and all questions count.';
$string['videotitle'] = 'Title';
$string['videotitle_help'] = 'A short title of the video. It is used as link text and helps learners who use a screen reader.';
$string['videourl'] = 'Video link';
$string['videourl_help'] = 'Choose a video with the button "Choose a link..." (for example from PeerTube) or paste the link of the video page. PeerTube videos of this site and other videos supported by the media players are shown as a player.';
$string['warning:externalimages'] = '{$a} picture(s) from other servers';
$string['warning:imagemissing'] = 'No picture chosen';
$string['warning:licensemissing'] = 'Licence missing: please complete source and licence';
$string['warning:videomissing'] = 'No valid video link';
$string['widthfull'] = 'Full width';
$string['widthhalf'] = 'Half width';
$string['widththird'] = 'One third';
$string['widthtwothirds'] = 'Two thirds';
$string['worksheet:checkcase'] = 'Check upper and lower case.';
$string['worksheet:clozesyntax'] = 'The text contains Cloze syntax like {1:SHORTANSWER:…}. Please use only fields in double square brackets.';
$string['worksheet:defaulthint'] = 'Some fields are not correct yet. Correct fields are marked green, wrong ones red. When you try again, the wrong entries are cleared; the correct ones stay.';
$string['worksheet:distractors'] = 'Additional words (distractors)';
$string['worksheet:distractors_help'] = 'Words that are shown in the word bank but do not belong in any gap, one per line or separated by commas.';
$string['worksheet:emptyfield'] = 'The field is empty.';
$string['worksheet:fieldcount'] = '{$a} field(s)';
$string['worksheet:invalid'] = 'The worksheet contains invalid fields: {$a}';
$string['worksheet:invalidchars'] = 'Fields must not contain <, >, {, }, [ or ]. An asterisk is only allowed as ~* (every other answer).';
$string['worksheet:invalidchoice'] = 'A drop-down list needs at least two options and exactly one option marked with *; typical mistakes (~) are not possible there.';
$string['worksheet:invalidnumber'] = 'Write a number like [[#3,5]] or [[#3,5±0,1]].';
$string['worksheet:mode'] = 'Learners';
$string['worksheet:mode_cloze'] = 'type into the fields';
$string['worksheet:mode_help'] = 'With "type into the fields" all kinds of fields are possible. With "drag words from a word bank" every field must contain exactly one word; the words of all fields and the additional words are shown above the text, and learners drag them into the gaps. This suits younger learners and language support.';
$string['worksheet:mode_wordbank'] = 'drag words from a word bank';
$string['worksheet:nocorrect'] = 'The field needs at least one correct answer.';
$string['worksheet:nofields'] = 'The worksheet has no fields. Mark fields with double square brackets, for example [[answer]].';
$string['worksheet:noquestion'] = 'The question of this worksheet is missing. Please open and save the worksheet again.';
$string['worksheet:print'] = 'Print';
$string['worksheet:printbutton'] = 'Print or save as PDF';
$string['worksheet:printname'] = 'Name:';
$string['worksheet:printsolution'] = 'Print solution';
$string['worksheet:questioncategory'] = 'Worksheets';
$string['worksheet:solution'] = 'Solution';
$string['worksheet:syntax'] = 'Fields: <code>[[answer|variant]]</code> text, <code>[[!Berlin]]</code> case sensitive, <code>[[Paris|~Lyon # feedback]]</code> typical mistake, <code>[[night|~* # feedback]]</code> feedback for any wrong answer, <code>[[#3,5±0,1]]</code> number, <code>[[Berlin|*Paris|Rome]]</code> drop-down list (* = correct). Feedback directly after the correct answer is only shown when the field is correct.';
$string['worksheet:toolong'] = 'An answer may have at most 100 characters.';
$string['worksheet:toomanyfields'] = 'A worksheet may have at most {$a} fields. Please split it into several worksheets.';
$string['worksheet:wordbank'] = 'Word bank:';
$string['worksheet:wordbankfield'] = 'In the word bank mode a field must contain exactly one word, without variants, numbers, lists or feedback.';
