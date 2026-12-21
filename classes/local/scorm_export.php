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
 * Export of a learning unit as SCORM 1.2 package.
 *
 * The package runs without Moodle: one HTML page with all pages of the unit, a small
 * player script (scorm/player.js) and the pictures. Questions are converted for the
 * player for the types true/false, multiple choice, short answer, numerical, matching and
 * gap fill (qtype_gapfill);
 * other types are shown as a note and do not count. Page rules and the navigation mode
 * work as in Moodle. Score and status are sent to the LMS (cmi.core.score.raw, lesson_status).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scorm_export {
    /** @var string[] Question types the player can show and check. */
    public const SUPPORTED_QTYPES = [
        'truefalse',
        'multichoice',
        'shortanswer',
        'numerical',
        'match',
        'gapfill',
        'multianswer',
        'ddwtos',
    ];

    /** @var array Files to put into the package: path in the package => stored_file or [string content]. */
    private array $files = [];

    /** @var bool Whether a page has an interactive graph; then JSXGraph goes into the package. */
    private bool $hasgraph = false;

    /** @var array Questions for the player, by key. */
    private array $questions = [];

    /** @var string[] Names of question types that could not be converted. */
    private array $unsupported = [];

    /**
     * Prepare the export of a unit.
     *
     * @param \stdClass $unit The learning unit.
     * @param \context_module $context The module context.
     * @param \stdClass $course The course.
     */
    public function __construct(
        /** @var \stdClass The learning unit. */
        private readonly \stdClass $unit,
        /** @var \context_module The module context. */
        private readonly \context_module $context,
        /** @var \stdClass The course. */
        private readonly \stdClass $course
    ) {
    }

    /**
     * Create the SCORM package.
     *
     * @return string Path of the zip file in a request directory.
     */
    public function export(): string {
        global $CFG;
        $manager = new content_manager($this->unit, $this->context);
        $pages = $manager->get_pages();
        $pagekeys = [];
        $number = 0;
        foreach ($pages as $page) {
            $pagekeys[(int) $page->id] = 'p' . (++$number);
        }

        $pagesdata = [];
        $sections = '';
        $blocknumber = 0;
        foreach ($pages as $page) {
            $key = $pagekeys[(int) $page->id];
            $blockshtml = '';
            $questionkeys = [];
            foreach ($manager->get_blocks((int) $page->id) as $block) {
                $blockkey = 'b' . (++$blocknumber);
                [$html, $questionkey] = $this->render_block($block, $blockkey);
                if ($questionkey !== null) {
                    $questionkeys[] = $questionkey;
                }
                if ($html === '') {
                    continue;
                }
                $width = block_layout::clean($block->width);
                // The type class has its own prefix, so it never collides with classes of the player (lu-question).
                $blockshtml .= \html_writer::div($html, 'lu-block lu-w' . $width . ' lu-type-' . $block->type);
            }
            $title = format_string($page->title, true, ['context' => $this->context]);
            $sections .= \html_writer::tag(
                'section',
                \html_writer::tag('h2', s($title), ['class' => 'lu-pagetitle']) . \html_writer::div($blockshtml, 'lu-row'),
                ['class' => 'lu-page', 'id' => $key, 'data-page' => $key, 'hidden' => 'hidden']
            );
            $entry = ['key' => $key, 'title' => $title, 'questions' => $questionkeys];
            if (page_rules::is_usable($page, array_keys($pagekeys))) {
                $entry['rule'] = [
                    'source' => $pagekeys[(int) $page->rulesource],
                    'threshold' => (int) $page->rulethreshold,
                    'pass' => $this->target_key((int) $page->rulepass, $pagekeys),
                    'fail' => $this->target_key((int) $page->rulefail, $pagekeys),
                ];
            }
            $pagesdata[] = $entry;
        }

        $data = [
            'title' => format_string($this->unit->name, true, ['context' => $this->context]),
            'navigation' => (int) $this->unit->navigation === navigation::FREE ? 'free' : 'guided',
            'requireanswered' => !empty($this->unit->requireanswered),
            'pages' => $pagesdata,
            'questions' => $this->questions,
            'strings' => $this->player_strings(),
        ];

        if ($this->hasgraph) {
            $this->files['graph.js'] = [(string) file_get_contents($CFG->dirroot . '/mod/learningunit/scorm/graph.js')];
            $this->files['jsxgraphcore.js'] = [(string) file_get_contents($CFG->dirroot . graph::LIBRARY)];
        }
        $this->files['index.html'] = [$this->index_html($data, $sections)];
        $this->files['imsmanifest.xml'] = [$this->manifest_xml($data['title'])];
        $this->files['player.js'] = [(string) file_get_contents($CFG->dirroot . '/mod/learningunit/scorm/player.js')];
        $this->files['player.css'] = [(string) file_get_contents($CFG->dirroot . '/mod/learningunit/scorm/player.css')];
        $this->files['flashcards.js'] = [(string) file_get_contents($CFG->dirroot . '/mod/learningunit/scorm/flashcards.js')];

        $zipfile = make_request_directory() . '/scorm.zip';
        if (!get_file_packer('application/zip')->archive_to_pathname($this->files, $zipfile)) {
            throw new \moodle_exception('error:packageexport', 'mod_learningunit');
        }
        return $zipfile;
    }

    /**
     * Names of the question types that the last export could not convert.
     *
     * @return string[]
     */
    public function get_unsupported_qtypes(): array {
        return array_values(array_unique($this->unsupported));
    }

    /**
     * File name of the SCORM package for download.
     *
     * @return string
     */
    public function filename(): string {
        return preg_replace('/\.lu\.zip$/', '', package::filename($this->unit)) . '_SCORM.zip';
    }

    /**
     * Key of a rule target for the player.
     *
     * @param int $target Page id, page_rules::NEXT or page_rules::END.
     * @param array $pagekeys Page id => key.
     * @return string Page key, "next" or "end".
     */
    private function target_key(int $target, array $pagekeys): string {
        if ($target === page_rules::END) {
            return 'end';
        }
        return $pagekeys[$target] ?? 'next';
    }

    /**
     * HTML of one block; files are copied into the package.
     *
     * @param \stdClass $block The block.
     * @param string $blockkey Key of the block in the package.
     * @return array [string html, string|null question key]
     */
    private function render_block(\stdClass $block, string $blockkey): array {
        $fs = get_file_storage();
        $areafiles = $fs->get_area_files(
            $this->context->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $block->id,
            'filepath, filename',
            false
        );
        foreach ($areafiles as $file) {
            $this->files['files/' . $blockkey . $file->get_filepath() . $file->get_filename()] = $file;
        }

        if (block_types::has_question($block->type)) {
            return $this->render_question($block, $blockkey);
        }
        if ($block->type === block_types::IMAGE) {
            return [$this->render_image($block, $blockkey, $areafiles), null];
        }
        if ($block->type === block_types::VIDEO) {
            return [$this->render_video($block), null];
        }
        if ($block->type === block_types::GRAPH) {
            $this->hasgraph = true;
            return [graph::render((string) $block->content, 'jsxgraphcore.js'), null];
        }
        if ($block->type === block_types::TEXTENTRY) {
            return [textentry::render_scorm((string) $block->content, $blockkey), null];
        }
        if ($block->type === block_types::FLASHCARDS) {
            // Plain text of the cards, escaped; Moodle filters are not available in the package.
            return [flashcards::render((string) $block->content, fn(string $text): string => s($text)), null];
        }
        $html = $this->text_html((string) $block->content, (int) $block->contentformat, 'files/' . $blockkey . '/');
        if ($block->type === block_types::NOTE) {
            $html = \html_writer::div(
                \html_writer::div(get_string('blocktype_note', 'mod_learningunit'), 'lu-notetitle') . $html,
                'lu-notebox'
            );
        }
        return [$html, null];
    }

    /**
     * Rich text for the package: file links point into the package, no Moodle filters.
     *
     * @param string $text The stored text.
     * @param int $format The text format.
     * @param string $filebase Path of the files in the package.
     * @return string
     */
    private function text_html(string $text, int $format, string $filebase): string {
        $text = str_replace('@@PLUGINFILE@@/', $filebase, $text);
        return format_text($text, $format, ['context' => $this->context, 'filter' => false]);
    }

    /**
     * HTML of an image block.
     *
     * @param \stdClass $block The block.
     * @param string $blockkey Key of the block.
     * @param \stored_file[] $files Files of the block.
     * @return string
     */
    private function render_image(\stdClass $block, string $blockkey, array $files): string {
        $file = $files ? reset($files) : null;
        if (!$file) {
            return '';
        }
        $settings = media_block::decode($block->content);
        $alt = !empty($settings['decorative']) ? '' : (string) ($settings['alt'] ?? '');
        $html = \html_writer::empty_tag('img', [
            'src' => 'files/' . $blockkey . $file->get_filepath() . rawurlencode($file->get_filename()),
            'alt' => $alt,
        ]);
        $caption = '';
        if (media_block::is_ai_generated($file, $settings)) {
            $caption .= \html_writer::div(media_block::ai_label('lu-ailabel'));
        }
        if (($settings['caption'] ?? '') !== '') {
            $caption .= \html_writer::div(s($settings['caption']));
        }
        $attribution = media_block::attribution_html($file, (string) ($settings['attribution'] ?? ''), $settings);
        if ($attribution !== '') {
            $caption .= \html_writer::div($attribution, 'lu-small');
        }
        if ($caption !== '') {
            $html .= \html_writer::tag('figcaption', $caption);
        }
        return \html_writer::tag('figure', $html);
    }

    /**
     * HTML of a video block: PeerTube and YouTube as embedded player, other links as link.
     *
     * @param \stdClass $block The block.
     * @return string
     */
    private function render_video(\stdClass $block): string {
        $settings = media_block::decode($block->content);
        $url = (string) ($settings['url'] ?? '');
        if (!media_block::is_allowed_url($url)) {
            return '';
        }
        $title = (string) ($settings['title'] ?? '');
        $embed = self::embed_url($url);
        if ($embed !== null) {
            $html = \html_writer::div(\html_writer::tag('iframe', '', [
                'src' => $embed,
                'title' => $title !== '' ? $title : $url,
                'allowfullscreen' => 'allowfullscreen',
                'sandbox' => 'allow-same-origin allow-scripts allow-popups',
                'loading' => 'lazy',
            ]), 'lu-video');
        } else {
            $html = \html_writer::tag('p', \html_writer::link($url, s($title !== '' ? $title : $url), ['target' => '_blank']));
        }
        if (($settings['caption'] ?? '') !== '') {
            $html .= \html_writer::div(s($settings['caption']), 'lu-small');
        }
        return $html;
    }

    /**
     * Embed address of a video link, if it is a PeerTube or YouTube video.
     *
     * @param string $url The link.
     * @return string|null
     */
    public static function embed_url(string $url): ?string {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        $origin = 'https://' . $host;
        if (preg_match('#^/videos/embed/[A-Za-z0-9-]+$#', $path)) {
            return $origin . $path;
        }
        if (preg_match('#^/(?:w|videos/watch)/([A-Za-z0-9-]+)$#', $path, $matches)) {
            return $origin . '/videos/embed/' . $matches[1];
        }
        if (in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com'], true)) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $id = (string) ($query['v'] ?? '');
            return preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id) ? 'https://www.youtube-nocookie.com/embed/' . $id : null;
        }
        if ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{6,20})$#', $path, $matches)) {
            return 'https://www.youtube-nocookie.com/embed/' . $matches[1];
        }
        return null;
    }

    /**
     * Placeholder of a question block and the question data for the player.
     *
     * @param \stdClass $block The question block.
     * @param string $blockkey Key of the block.
     * @return array [string html, string|null question key]
     */
    private function render_question(\stdClass $block, string $blockkey): array {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        $questionid = (new question_blocks($this->context))->get_questionid((int) $block->id);
        if (!$questionid) {
            return ['', null];
        }
        $question = \question_bank::load_question($questionid);
        $qtype = $question->get_type_name();
        $data = self::question_data($question, $this->question_text_function($question, 'q' . $blockkey));
        if ($data === null) {
            $this->unsupported[] = \question_bank::get_qtype_name($qtype);
            $text = get_string('scormunsupported', 'mod_learningunit', \question_bank::get_qtype_name($qtype));
            return [\html_writer::div(s($text), 'lu-unsupported'), null];
        }
        $key = 'q' . $blockkey;
        $this->questions[$key] = $data;
        return [\html_writer::div('', 'lu-question', ['data-question' => $key]), $key];
    }

    /**
     * Function that turns a text of the question into HTML for the package and copies its files.
     *
     * @param \question_definition $question The question.
     * @param string $key Key of the question in the package.
     * @return callable (string text, int format, string filearea, int itemid) => string html
     */
    private function question_text_function(\question_definition $question, string $key): callable {
        $fs = get_file_storage();
        return function (
            string $text,
            int $format,
            string $component,
            string $filearea,
            int $itemid
        ) use (
            $question,
            $key,
            $fs
        ): string {
            $base = 'files/' . $key . '/' . $filearea . '/' . $itemid . '/';
            if (str_contains($text, '@@PLUGINFILE@@')) {
                $files = $fs->get_area_files($question->contextid, $component, $filearea, $itemid, 'filepath, filename', false);
                foreach ($files as $file) {
                    $this->files[$base . ltrim($file->get_filepath(), '/') . $file->get_filename()] = $file;
                }
            }
            return $this->text_html($text, $format, $base);
        };
    }

    /**
     * Data of a question for the player.
     *
     * @param \question_definition $question The question.
     * @param callable $html Turns a text into HTML (text, format, component, filearea, itemid).
     * @return array|null Null if the type is not supported.
     */
    public static function question_data(\question_definition $question, callable $html): ?array {
        $qtype = $question->get_type_name();
        if (!in_array($qtype, self::SUPPORTED_QTYPES, true)) {
            return null;
        }
        $questiontext = $question->questiontext;
        if ($qtype === 'gapfill') {
            // The gaps become markers that survive the text cleaning; the player puts the fields there.
            $questiontext = '';
            foreach (array_values($question->textfragments) as $index => $fragment) {
                $questiontext .= ($index > 0 ? '[[LUGAP_' . $index . ']]' : '') . $fragment;
            }
        }
        if ($qtype === 'multianswer') {
            if (!self::cloze_supported($question)) {
                return null;
            }
            $questiontext = preg_replace('/\{#(\d+)\}/', '[[LUGAP_$1]]', $questiontext);
        }
        if ($qtype === 'ddwtos') {
            $questiontext = '';
            foreach (array_values($question->textfragments) as $index => $fragment) {
                $questiontext .= ($index > 0 ? '[[LUGAP_' . $index . ']]' : '') . $fragment;
            }
        }
        $data = [
            'type' => $qtype,
            'mark' => (float) $question->defaultmark,
            'text' => $html(
                $questiontext,
                (int) $question->questiontextformat,
                'question',
                'questiontext',
                $question->id
            ),
            'general' => $question->generalfeedback === '' ? '' : $html(
                $question->generalfeedback,
                (int) $question->generalfeedbackformat,
                'question',
                'generalfeedback',
                $question->id
            ),
        ];
        $answerfeedback = static fn(\question_answer $answer): string => $answer->feedback === '' ? '' : $html(
            $answer->feedback,
            (int) $answer->feedbackformat,
            'question',
            'answerfeedback',
            $answer->id
        );
        switch ($qtype) {
            case 'truefalse':
                $data['right'] = (bool) $question->rightanswer;
                $data['feedbacktrue'] = $html(
                    $question->truefeedback,
                    (int) $question->truefeedbackformat,
                    'question',
                    'answerfeedback',
                    (int) $question->trueanswerid
                );
                $data['feedbackfalse'] = $html(
                    $question->falsefeedback,
                    (int) $question->falsefeedbackformat,
                    'question',
                    'answerfeedback',
                    (int) $question->falseanswerid
                );
                break;
            case 'multichoice':
                $data['single'] = $question instanceof \qtype_multichoice_single_question;
                $data['answers'] = [];
                foreach ($question->answers as $answer) {
                    $data['answers'][] = [
                        'text' => $html($answer->answer, (int) $answer->answerformat, 'question', 'answer', $answer->id),
                        'fraction' => (float) $answer->fraction,
                        'feedback' => $answerfeedback($answer),
                    ];
                }
                break;
            case 'shortanswer':
                $data['usecase'] = !empty($question->usecase);
                $data['answers'] = [];
                foreach ($question->answers as $answer) {
                    $data['answers'][] = [
                        'pattern' => (string) $answer->answer,
                        'fraction' => (float) $answer->fraction,
                        'feedback' => $answerfeedback($answer),
                    ];
                }
                break;
            case 'numerical':
                $data['answers'] = [];
                foreach ($question->answers as $answer) {
                    $entry = ['fraction' => (float) $answer->fraction, 'feedback' => $answerfeedback($answer)];
                    if ((string) $answer->answer === '*') {
                        $entry['any'] = true;
                    } else {
                        [$entry['min'], $entry['max']] = $answer->get_tolerance_interval();
                    }
                    $data['answers'][] = $entry;
                }
                break;
            case 'gapfill':
                $data['gaps'] = array_values(array_map('strval', $question->places));
                $data['casesensitive'] = !empty($question->casesensitive);
                $data['disableregex'] = !empty($question->disableregex);
                $data['noduplicates'] = !empty($question->noduplicates);
                $data['display'] = in_array($question->answerdisplay, ['dropdown', 'dragdrop'], true) ? 'select' : 'text';
                $options = [];
                foreach ($question->allanswers as $answer) {
                    foreach (explode('|', (string) $answer) as $option) {
                        $option = trim(htmlspecialchars_decode($option));
                        if ($option !== '' && !preg_match('/^!.*!$/', $option)) {
                            $options[$option] = $option;
                        }
                    }
                }
                $options = array_values($options);
                sort($options, SORT_NATURAL | SORT_FLAG_CASE);
                $data['options'] = $options;
                break;
            case 'multianswer':
                $data['gaps'] = self::cloze_gaps($question, $answerfeedback);
                break;
            case 'ddwtos':
                [$data['words'], $data['gaps']] = self::wordbank_data($question);
                break;
            case 'match':
                $data['stems'] = [];
                foreach ($question->stems as $stemid => $stem) {
                    $data['stems'][] = [
                        'text' => $html($stem, (int) $question->stemformat[$stemid], 'qtype_match', 'subquestion', $stemid),
                        'right' => (int) $question->right[$stemid],
                    ];
                }
                $data['choices'] = [];
                foreach ($question->choices as $choiceid => $choice) {
                    $data['choices'][] = ['id' => (int) $choiceid, 'text' => format_string($choice)];
                }
                break;
        }
        return $data;
    }

    /**
     * Whether the player can show every field of a cloze question.
     *
     * @param \question_definition $question Cloze question.
     * @return bool
     */
    private static function cloze_supported(\question_definition $question): bool {
        foreach ($question->subquestions as $subq) {
            $supported = $subq instanceof \qtype_shortanswer_question
                || $subq instanceof \qtype_numerical_question
                || $subq instanceof \qtype_multichoice_single_question;
            if (!$supported) {
                return false;
            }
        }
        return (bool) $question->subquestions;
    }

    /**
     * Fields of a cloze question for the player, in the order of the placeholders.
     *
     * @param \question_definition $question Cloze question.
     * @param callable $answerfeedback Turns the feedback of an answer into HTML.
     * @return array
     */
    private static function cloze_gaps(\question_definition $question, callable $answerfeedback): array {
        $gaps = [];
        foreach ($question->subquestions as $index => $subq) {
            $gap = ['n' => (int) $index, 'mark' => (float) $subq->defaultmark, 'answers' => []];
            if ($subq instanceof \qtype_multichoice_single_question) {
                $gap['kind'] = 'select';
                foreach ($subq->answers as $answer) {
                    $gap['answers'][] = [
                        'text' => trim(html_to_text(format_string($answer->answer), 0, false)),
                        'fraction' => (float) $answer->fraction,
                        'feedback' => $answerfeedback($answer),
                    ];
                }
            } else if ($subq instanceof \qtype_numerical_question) {
                $gap['kind'] = 'number';
                foreach ($subq->answers as $answer) {
                    $entry = ['fraction' => (float) $answer->fraction, 'feedback' => $answerfeedback($answer)];
                    if ((string) $answer->answer === '*') {
                        $entry['any'] = true;
                    } else {
                        [$entry['min'], $entry['max']] = $answer->get_tolerance_interval();
                    }
                    $gap['answers'][] = $entry;
                }
            } else {
                $gap['kind'] = 'text';
                $gap['usecase'] = !empty($subq->usecase);
                foreach ($subq->answers as $answer) {
                    $gap['answers'][] = [
                        'pattern' => (string) $answer->answer,
                        'fraction' => (float) $answer->fraction,
                        'feedback' => $answerfeedback($answer),
                    ];
                }
            }
            $gaps[] = $gap;
        }
        usort($gaps, fn(array $a, array $b): int => $a['n'] <=> $b['n']);
        return $gaps;
    }

    /**
     * Words and gaps of a drag and drop into text question for the player.
     *
     * @param \question_definition $question Drag and drop into text question.
     * @return array Words (text, group, infinite) and gaps (group, right word index).
     */
    private static function wordbank_data(\question_definition $question): array {
        $words = [];
        $indexes = [];
        foreach ($question->choices as $group => $choices) {
            foreach ($choices as $no => $choice) {
                $indexes[$group][$no] = count($words);
                $words[] = [
                    'text' => trim(html_to_text(format_string($choice->text), 0, false)),
                    'group' => (int) $group,
                    'infinite' => !empty($choice->infinite),
                ];
            }
        }
        $gaps = [];
        foreach ($question->places as $place => $group) {
            $gaps[] = ['group' => (int) $group, 'right' => $indexes[$group][$question->rightchoices[$place]] ?? -1];
        }
        return [$words, $gaps];
    }

    /**
     * Texts of the player in the language of the exporting user.
     *
     * @return array
     */
    private function player_strings(): array {
        $keys = ['scormcheck', 'scormcorrect', 'scormpartial', 'scormwrong', 'scormnext', 'scormprevious', 'scormend',
            'scormlocked', 'scormyouranswer', 'scormchoose', 'tableofcontents', 'scormscore', 'scormskipped', 'scormtrue',
            'scormfalse', 'scormpageof', 'scormgap', 'scormwordbank', 'scormwordbankhint', 'worksheet:checkcase', 'savepdf',
            'textentry:scormsaved', 'textentry:scormtoolong'];
        $strings = [];
        foreach ($keys as $key) {
            $strings[$key] = get_string($key, 'mod_learningunit');
        }
        return $strings;
    }

    /**
     * The HTML page of the package.
     *
     * @param array $data Data for the player.
     * @param string $sections HTML of the pages.
     * @return string
     */
    private function index_html(array $data, string $sections): string {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
            | JSON_HEX_APOS | JSON_HEX_QUOT);
        $lang = current_language();
        $title = s($data['title']);
        return '<!DOCTYPE html>' . "\n"
            . '<html lang="' . s($lang) . '"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . '</title><link rel="stylesheet" href="player.css"></head><body>'
            . '<div class="lu-app">'
            . '<header class="lu-header"><div class="lu-headline"><h1>' . $title . '</h1>'
            . '<span class="lu-counter" aria-live="polite"></span></div>'
            . '<div class="lu-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100">'
            . '<div class="lu-progressbar"></div></div></header>'
            . '<div class="lu-layout">'
            . '<aside class="lu-sidebar"><button type="button" class="lu-toctoggle" aria-expanded="false"></button>'
            . '<nav class="lu-toc" aria-label="' . s($data['strings']['tableofcontents']) . '"></nav></aside>'
            . '<main class="lu-main"><div class="lu-card">'
            . $sections
            . '</div><div class="lu-nav"><button type="button" class="lu-prev"></button>'
            . '<span class="lu-status" aria-live="polite"></span>'
            . '<button type="button" class="lu-print">' . s($data['strings']['savepdf']) . '</button>'
            . '<button type="button" class="lu-next"></button></div>'
            . '</main></div></div>'
            . '<script type="application/json" id="lu-data">' . $json . '</script>'
            . '<script src="player.js"></script><script src="flashcards.js"></script>'
            . ($this->hasgraph ? '<script src="graph.js"></script>' : '') . '</body></html>';
    }

    /**
     * SCORM 1.2 manifest with one SCO.
     *
     * @param string $title Title of the unit.
     * @return string
     */
    private function manifest_xml(string $title): string {
        $title = htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $files = '';
        foreach (array_keys($this->files) as $path) {
            if ($path !== 'imsmanifest.xml') {
                $files .= '      <file href="' . htmlspecialchars($path, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '"/>' . "\n";
            }
        }
        $files .= '      <file href="player.js"/>' . "\n" . '      <file href="player.css"/>' . "\n"
            . '      <file href="flashcards.js"/>' . "\n";
        $identifier = 'LU-' . $this->unit->id . '-' . time();
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<manifest identifier="' . $identifier . '" version="1.0"'
            . ' xmlns="http://www.imsproject.org/xsd/imscp_rootv1p1p2"'
            . ' xmlns:adlcp="http://www.adlnet.org/xsd/adlcp_rootv1p2"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            . ' xsi:schemaLocation="http://www.imsproject.org/xsd/imscp_rootv1p1p2 imscp_rootv1p1p2.xsd'
            . ' http://www.imsglobal.org/xsd/imsmd_rootv1p2p1 imsmd_rootv1p2p1.xsd'
            . ' http://www.adlnet.org/xsd/adlcp_rootv1p2 adlcp_rootv1p2.xsd">' . "\n"
            . '  <metadata><schema>ADL SCORM</schema><schemaversion>1.2</schemaversion></metadata>' . "\n"
            . '  <organizations default="ORG-1"><organization identifier="ORG-1"><title>' . $title . '</title>' . "\n"
            . '    <item identifier="ITEM-1" identifierref="RES-1"><title>' . $title . '</title></item>' . "\n"
            . '  </organization></organizations>' . "\n"
            . '  <resources>' . "\n"
            . '    <resource identifier="RES-1" type="webcontent" adlcp:scormtype="sco" href="index.html">' . "\n"
            . $files
            . '    </resource>' . "\n"
            . '  </resources>' . "\n"
            . '</manifest>' . "\n";
    }
}
