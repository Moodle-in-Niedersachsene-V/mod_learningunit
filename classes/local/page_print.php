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
 * A page of a learning unit on paper: all blocks in their order, as worksheet or with the solution.
 *
 * Questions are printed with their text and a place for the answer; files of questions are served
 * through the preview callback of this module (mod_learningunit_question_preview_pluginfile).
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_print {
    /** @var string Empty box for a choice. */
    private const BOX = "\u{2610}";

    /** @var string Ticked box for the right choice. */
    private const TICKED = "\u{2612}";

    /**
     * HTML of all blocks of a page.
     *
     * @param content_manager $manager Content of the unit.
     * @param \context_module $context Module context.
     * @param int $pageid Page id.
     * @param bool $solution Whether to show the solution.
     * @return string HTML
     */
    public static function page_html(content_manager $manager, \context_module $context, int $pageid, bool $solution): string {
        $html = '';
        $number = 0;
        $questionblocks = new question_blocks($context);
        foreach ($manager->get_blocks($pageid) as $block) {
            if (block_types::has_question($block->type)) {
                $number++;
            }
            $html .= self::block_html($block, $context, $questionblocks, $solution, $number);
        }
        return $html;
    }

    /**
     * HTML of one block.
     *
     * @param \stdClass $block The block.
     * @param \context_module $context Module context.
     * @param question_blocks $questionblocks Question references of the unit.
     * @param bool $solution Whether to show the solution.
     * @param int $number Number of the task, for question blocks.
     * @return string HTML
     */
    public static function block_html(
        \stdClass $block,
        \context_module $context,
        question_blocks $questionblocks,
        bool $solution,
        int $number = 0,
    ): string {
        $type = (string) $block->type;
        if ($type === block_types::WORKSHEET) {
            $html = worksheet::print_html((string) $block->content, $context, $solution);
            return self::wrap(self::task_label($number) . $html, 'worksheet');
        }
        if ($type === block_types::QUESTION) {
            $questionid = $questionblocks->get_questionid((int) $block->id);
            $html = $questionid
                ? self::question_html($questionid, $context, $solution)
                : \html_writer::div(get_string('print:questionmissing', 'mod_learningunit'), 'text-muted');
            return self::wrap(self::task_label($number) . $html, 'question');
        }
        if ($type === block_types::GRAPH) {
            $html = graph::render((string) $block->content, (new \moodle_url(graph::LIBRARY))->out(false), true, $solution);
            return $html === '' ? '' : self::wrap($html, 'graph');
        }
        if ($type === block_types::TEXTENTRY) {
            return self::wrap(textentry::print_html((string) $block->content), 'textentry');
        }
        if ($type === block_types::FLASHCARDS) {
            return self::wrap(self::flashcards_html((string) $block->content, $context, $solution), 'flashcards');
        }
        if ($type === block_types::IMAGE) {
            $html = media_block::render_image($context, $block);
            return $html === '' ? '' : self::wrap($html, 'image');
        }
        if ($type === block_types::VIDEO) {
            $html = media_block::render_video($context, $block);
            return $html === '' ? '' : self::wrap(
                \html_writer::tag('strong', get_string('print:video', 'mod_learningunit')) . ' ' . $html,
                'video'
            );
        }
        $content = file_rewrite_pluginfile_urls(
            (string) $block->content,
            'pluginfile.php',
            $context->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $block->id
        );
        $html = format_text($content, (int) $block->contentformat, ['context' => $context]);
        return self::wrap($html, $type === block_types::NOTE ? 'note' : 'text');
    }

    /**
     * Wraps a block for printing.
     *
     * @param string $html Content.
     * @param string $kind Kind of block, part of the class name.
     * @return string HTML
     */
    private static function wrap(string $html, string $kind): string {
        return \html_writer::div($html, 'mod-learningunit-print-block mod-learningunit-print-' . $kind);
    }

    /**
     * Label "Task n" above a question.
     *
     * @param int $number Number of the task.
     * @return string HTML
     */
    private static function task_label(int $number): string {
        if ($number < 1) {
            return '';
        }
        return \html_writer::div(get_string('print:task', 'mod_learningunit', $number), 'mod-learningunit-print-task');
    }

    /**
     * Flashcards as a table: front and back; the back stays empty on the worksheet.
     *
     * @param string $content Stored cards.
     * @param \context_module $context Module context.
     * @param bool $solution Whether to fill in the backs.
     * @return string HTML
     */
    private static function flashcards_html(string $content, \context_module $context, bool $solution): string {
        $format = flashcards::moodle_formatter($context);
        $table = new \html_table();
        $table->head = [get_string('flashcards:front', 'mod_learningunit'), get_string('flashcards:back', 'mod_learningunit')];
        $table->attributes['class'] = 'generaltable mod-learningunit-print-cards';
        foreach (flashcards::decode($content)['cards'] as $card) {
            $table->data[] = [$format($card['front']), $solution ? $format($card['back']) : ''];
        }
        return $table->data ? \html_writer::table($table) : '';
    }

    /**
     * A question on paper: text, a place for the answer and, with the solution, the right answer.
     *
     * @param int $questionid Question id.
     * @param \context_module $context Module context.
     * @param bool $solution Whether to show the solution.
     * @return string HTML
     */
    public static function question_html(int $questionid, \context_module $context, bool $solution): string {
        try {
            $question = \question_bank::load_question($questionid);
        } catch (\Throwable $e) {
            return \html_writer::div(get_string('print:questionmissing', 'mod_learningunit'), 'text-muted');
        }
        $qtype = $question->get_type_name();
        if ($qtype === 'stack' || $question instanceof \qtype_missingtype_question) {
            return \html_writer::tag('p', format_string($question->name), ['class' => 'fw-bold'])
                . \html_writer::div(get_string('print:onlineonly', 'mod_learningunit'), 'text-muted');
        }
        $text = (string) $question->questiontext;
        $tokens = [];
        $extra = '';
        if ($question instanceof \qtype_multianswer_question) {
            $text = preg_replace_callback('/\{#(\d+)\}/', function (array $match) use ($question, $solution, &$tokens): string {
                $token = 'LUPRINTGAP' . $match[1] . 'X';
                $subq = $question->subquestions[(int) $match[1]] ?? null;
                $tokens[$token] = self::blank($solution && $subq ? self::cloze_answer($subq) : '');
                return $token;
            }, $text);
        } else if ($question instanceof \qtype_gapselect_question_base) {
            [$text, $tokens, $extra] = self::gaps_text($question, $text, $solution);
        }
        $html = strtr(self::format_question_text(
            $question,
            $text,
            (int) $question->questiontextformat,
            'questiontext',
            (int) $question->id,
            $context
        ), $tokens);
        $html = $extra . $html;

        if ($question instanceof \qtype_multichoice_base) {
            return $html . self::choices_html($question, $context, $solution);
        }
        if ($question instanceof \qtype_truefalse_question) {
            $items = [];
            foreach ([true => 'true', false => 'false'] as $value => $string) {
                $right = $solution && (bool) $question->rightanswer === (bool) $value;
                $items[] = self::choice_line(get_string($string, 'qtype_truefalse'), $right);
            }
            return $html . \html_writer::div(implode('', $items), 'mod-learningunit-print-choices');
        }
        if ($question instanceof \qtype_match_question) {
            return $html . self::match_html($question, $context, $solution);
        }
        if ($question instanceof \qtype_multianswer_question || $question instanceof \qtype_gapselect_question_base) {
            return $html;
        }
        return $html . self::answer_area($question, $solution);
    }

    /**
     * Formats a text of a question; its files are served through the preview callback of this module.
     *
     * @param \question_definition $question The question.
     * @param string $text Text.
     * @param int $format Text format.
     * @param string $filearea File area of the text.
     * @param int $itemid Item id of the files.
     * @param \context_module $context Module context.
     * @return string HTML
     */
    private static function format_question_text(
        \question_definition $question,
        string $text,
        int $format,
        string $filearea,
        int $itemid,
        \context_module $context,
    ): string {
        $text = question_rewrite_question_preview_urls(
            $text,
            $question->id,
            $question->contextid,
            'question',
            $filearea,
            $itemid,
            $context->id,
            'mod_learningunit'
        );
        return format_text($text, $format, ['context' => $context, 'para' => false]);
    }

    /**
     * A blank line or, with the solution, the answer on it.
     *
     * @param string $answer Answer as plain text, empty for a blank.
     * @return string HTML
     */
    private static function blank(string $answer): string {
        if ($answer === '') {
            return \html_writer::span('', 'mod-learningunit-print-blank');
        }
        return \html_writer::span(s($answer), 'mod-learningunit-print-solution');
    }

    /**
     * The right answer of one field of a cloze question.
     *
     * @param \question_definition $subq The sub question.
     * @return string Plain text.
     */
    private static function cloze_answer(\question_definition $subq): string {
        $best = null;
        foreach ($subq->answers ?? [] as $answer) {
            if ($best === null || $answer->fraction > $best->fraction) {
                $best = $answer;
            }
        }
        return $best ? trim(html_to_text(format_string($best->answer), 0, false)) : '';
    }

    /**
     * Text of a gap select or drag and drop into text question with blanks and the word bank.
     *
     * @param \qtype_gapselect_question_base $question The question.
     * @param string $text Question text with [[n]] placeholders.
     * @param bool $solution Whether to fill in the right words.
     * @return array Text with tokens, tokens to replace and the word bank.
     */
    private static function gaps_text(\qtype_gapselect_question_base $question, string $text, bool $solution): array {
        $tokens = [];
        $text = preg_replace_callback('/\[\[(\d+)\]\]/', function (array $match) use ($question, $solution, &$tokens): string {
            $place = (int) $match[1];
            $token = 'LUPRINTGAP' . $place . 'X';
            $answer = '';
            if ($solution && isset($question->places[$place], $question->rightchoices[$place])) {
                $choice = $question->choices[$question->places[$place]][$question->rightchoices[$place]] ?? null;
                $answer = $choice ? trim(html_to_text(format_string($choice->text), 0, false)) : '';
            }
            $tokens[$token] = self::blank($answer);
            return $token;
        }, $text);
        $words = [];
        foreach ($question->choices as $choices) {
            foreach ($choices as $choice) {
                $words[] = trim(html_to_text(format_string($choice->text), 0, false));
            }
        }
        $words = array_unique(array_filter($words, fn(string $word): bool => $word !== ''));
        \core_collator::asort($words);
        $items = array_map(fn(string $word): string => \html_writer::span(s($word), 'mod-learningunit-print-word'), $words);
        $bank = \html_writer::div(
            \html_writer::tag('strong', get_string('worksheet:wordbank', 'mod_learningunit')) . ' ' . implode(' ', $items),
            'mod-learningunit-print-wordbank'
        );
        return [$text, $tokens, $bank];
    }

    /**
     * Options of a multiple choice question with boxes.
     *
     * @param \qtype_multichoice_base $question The question.
     * @param \context_module $context Module context.
     * @param bool $solution Whether to tick the right options.
     * @return string HTML
     */
    private static function choices_html(\qtype_multichoice_base $question, \context_module $context, bool $solution): string {
        $items = [];
        foreach ($question->answers as $answer) {
            $text = self::format_question_text(
                $question,
                (string) $answer->answer,
                (int) $answer->answerformat,
                'answer',
                (int) $answer->id,
                $context
            );
            $items[] = self::choice_line($text, $solution && $answer->fraction > 0, false);
        }
        return \html_writer::div(implode('', $items), 'mod-learningunit-print-choices');
    }

    /**
     * One option with a box.
     *
     * @param string $text Text of the option.
     * @param bool $right Whether to tick the box.
     * @param bool $escape Whether the text is plain text.
     * @return string HTML
     */
    private static function choice_line(string $text, bool $right, bool $escape = true): string {
        $box = \html_writer::span($right ? self::TICKED : self::BOX, 'mod-learningunit-print-box');
        $label = $escape ? s($text) : $text;
        return \html_writer::div(
            $box . ' ' . ($right ? \html_writer::tag('strong', $label) : $label),
            'mod-learningunit-print-option'
        );
    }

    /**
     * Matching question: each item with a blank, the answers listed below.
     *
     * @param \qtype_match_question $question The question.
     * @param \context_module $context Module context.
     * @param bool $solution Whether to fill in the answers.
     * @return string HTML
     */
    private static function match_html(\qtype_match_question $question, \context_module $context, bool $solution): string {
        $table = new \html_table();
        $table->attributes['class'] = 'generaltable mod-learningunit-print-match';
        foreach ($question->stems as $key => $stem) {
            $answer = '';
            if ($solution) {
                $answer = trim(html_to_text(format_string($question->choices[$question->right[$key]] ?? ''), 0, false));
            }
            $format = (int) ($question->stemformat[$key] ?? FORMAT_HTML);
            $stemhtml = self::format_question_text($question, (string) $stem, $format, 'subquestion', (int) $key, $context);
            $table->data[] = [$stemhtml, self::blank($answer)];
        }
        $choices = array_map(fn($choice): string => trim(html_to_text(format_string($choice), 0, false)), $question->choices);
        $choices = array_unique($choices);
        \core_collator::asort($choices);
        $items = array_map(fn(string $word): string => \html_writer::span(s($word), 'mod-learningunit-print-word'), $choices);
        return \html_writer::div(
            \html_writer::tag('strong', get_string('print:answers', 'mod_learningunit')) . ' ' . implode(' ', $items),
            'mod-learningunit-print-wordbank'
        ) . \html_writer::table($table);
    }

    /**
     * Lines for the answer; with the solution the right answer as Moodle summarises it.
     *
     * @param \question_definition $question The question.
     * @param bool $solution Whether to show the solution.
     * @return string HTML
     */
    private static function answer_area(\question_definition $question, bool $solution): string {
        $answer = '';
        if ($solution) {
            try {
                $question->start_attempt(new \question_attempt_step(), 1);
                $response = $question->get_correct_response();
                $answer = $response ? (string) $question->summarise_response($response) : '';
            } catch (\Throwable $e) {
                $answer = '';
            }
            if ($answer === '') {
                $answer = get_string('print:nosolution', 'mod_learningunit');
            }
            return \html_writer::div(
                \html_writer::tag('strong', get_string('worksheet:solution', 'mod_learningunit') . ':') . ' ' . s($answer),
                'mod-learningunit-print-answer mod-learningunit-print-solution-box'
            );
        }
        $lines = $question->get_type_name() === 'essay' ? 6 : 2;
        return \html_writer::div(
            str_repeat(\html_writer::div('', 'mod-learningunit-print-line'), $lines),
            'mod-learningunit-print-answer'
        );
    }
}
