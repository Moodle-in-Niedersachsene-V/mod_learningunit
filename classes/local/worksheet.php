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
 * Worksheets: text with fields that learners fill in.
 *
 * The teacher writes the text in the editor and marks fields with double square brackets.
 * Options of a field are separated by a vertical bar; " # " starts the feedback of an option:
 *
 * - [[answer]], [[colour|color]]: text field, every variant is correct;
 * - [[!Berlin]]: text field that respects upper and lower case;
 * - [[Paris|~Lyon # second largest city|~* # Sorry, wrong]]: ~ marks a typical mistake
 *   with its own feedback, ~* stands for every other answer;
 * - [[#3,5]], [[#3,5±0,1]], [[#40|~4 # that would be mm]]: number, optionally with tolerance;
 * - [[Berlin|*Paris # Right!|Rome]]: drop-down list, the star marks the correct option.
 *
 * In the mode "type in" the text becomes a Cloze question (qtype_multianswer). In the
 * mode "word bank" the fields must be single words; the text becomes a drag and drop
 * into text question (qtype_ddwtos) with the words and optional distractors.
 *
 * The block content is JSON with the text, the mode and the distractors. Texts of
 * older versions (plain HTML) are read as worksheets in the mode "type in".
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class worksheet {
    /** @var string Pattern of a field. */
    private const FIELD = '~\[\[(.*?)\]\]~s';

    /** @var string Mode: learners type into fields (Cloze). */
    public const MODE_TYPE = 'cloze';

    /** @var string Mode: learners drag words from a word bank (drag and drop into text). */
    public const MODE_WORDBANK = 'wordbank';

    /** @var int Maximum number of fields of a worksheet. */
    public const MAX_FIELDS = 30;

    /** @var int Maximum number of distractors in the word bank. */
    public const MAX_DISTRACTORS = 15;

    /** @var int Maximum length of an answer. */
    private const MAX_ANSWER = 100;

    /** @var int Maximum length of a feedback. */
    private const MAX_FEEDBACK = 300;

    /**
     * Read the content of a worksheet block.
     *
     * @param string $content Stored block content.
     * @return array ['html' => string, 'mode' => string, 'distractors' => string[]]
     */
    public static function decode(string $content): array {
        $data = str_starts_with(ltrim($content), '{') ? json_decode($content, true) : null;
        if (!is_array($data) || !isset($data['html'])) {
            return ['html' => $content, 'mode' => self::MODE_TYPE, 'distractors' => []];
        }
        $mode = ($data['mode'] ?? '') === self::MODE_WORDBANK ? self::MODE_WORDBANK : self::MODE_TYPE;
        return [
            'html' => (string) $data['html'],
            'mode' => $mode,
            'distractors' => self::clean_distractors((array) ($data['distractors'] ?? [])),
        ];
    }

    /**
     * Content of a worksheet block for storing.
     *
     * @param string $html Text of the teacher (cleaned).
     * @param string $mode Mode.
     * @param string[] $distractors Additional words of the word bank.
     * @return string JSON
     */
    public static function encode(string $html, string $mode, array $distractors): string {
        return json_encode([
            'html' => $html,
            'mode' => $mode === self::MODE_WORDBANK ? self::MODE_WORDBANK : self::MODE_TYPE,
            'distractors' => $mode === self::MODE_WORDBANK ? self::clean_distractors($distractors) : [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Distractors from a list or from text with one word per line or comma.
     *
     * @param array|string $distractors The distractors.
     * @return string[]
     */
    public static function clean_distractors($distractors): array {
        if (is_string($distractors)) {
            $distractors = preg_split('~[\r\n,;]+~', $distractors);
        }
        $clean = [];
        foreach ($distractors as $word) {
            $word = is_scalar($word) ? trim(preg_replace('~\s+~u', ' ', strip_tags((string) $word))) : '';
            $word = \core_text::substr($word, 0, self::MAX_ANSWER);
            if ($word !== '' && !preg_match('~[<>{}\[\]|#]~', $word) && !in_array($word, $clean, true)) {
                $clean[] = $word;
            }
        }
        return array_slice($clean, 0, self::MAX_DISTRACTORS);
    }

    /**
     * Plain text of a field as the teacher wrote it.
     *
     * @param string $html Inner HTML of the field.
     * @return string
     */
    private static function field_text(string $html): string {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('~\s+~u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    /**
     * Number of fields in a worksheet.
     *
     * @param string $content Stored block content or text of the teacher.
     * @return int
     */
    public static function count_fields(string $content): int {
        return preg_match_all(self::FIELD, self::decode($content)['html']);
    }

    /**
     * Short plain text of a worksheet with fields shown as gaps.
     *
     * @param string $content Stored block content or text of the teacher.
     * @return string
     */
    public static function preview_text(string $content): string {
        return trim(html_to_text(preg_replace(self::FIELD, ' ___ ', self::decode($content)['html']), 0, false));
    }

    /**
     * Split an option into text and feedback.
     *
     * @param string $option The option.
     * @return array [text, feedback]
     */
    private static function split_feedback(string $option): array {
        $parts = explode('#', $option, 2);
        return [trim($parts[0]), trim($parts[1] ?? '')];
    }

    /**
     * Read one field.
     *
     * @param string $text Plain text of the field.
     * @return array Field with type (shortanswer, numerical, multichoice) and its options; key error on failure.
     */
    public static function parse_field(string $text): array {
        if ($text === '') {
            return ['error' => 'worksheet:emptyfield'];
        }
        if (preg_match('~[<>{}\[\]]~u', $text)) {
            return ['error' => 'worksheet:invalidchars'];
        }
        $numeric = str_starts_with($text, '#');
        $casesensitive = !$numeric && str_starts_with($text, '!');
        if ($numeric || $casesensitive) {
            $text = trim(substr($text, 1));
        }
        $options = array_values(array_filter(array_map('trim', explode('|', $text)), fn(string $o): bool => $o !== ''));
        if (!$options) {
            return ['error' => 'worksheet:emptyfield'];
        }

        $answers = [];
        $starred = 0;
        foreach ($options as $option) {
            $wrong = str_starts_with($option, '~');
            $correct = str_starts_with($option, '*') && !$numeric;
            if ($wrong || $correct) {
                $option = ltrim(substr($option, 1));
            }
            [$value, $feedback] = self::split_feedback($option);
            $toolong = \core_text::strlen($value) > self::MAX_ANSWER || \core_text::strlen($feedback) > self::MAX_FEEDBACK;
            if ($value === '' || $toolong) {
                return ['error' => $value === '' ? 'worksheet:emptyfield' : 'worksheet:toolong'];
            }
            $starred += $correct ? 1 : 0;
            $answers[] = ['text' => $value, 'feedback' => $feedback, 'wrong' => $wrong, 'star' => $correct];
        }

        if ($numeric) {
            foreach ($answers as &$answer) {
                if ($answer['wrong'] && $answer['text'] === '*') {
                    $answer['value'] = null;
                    $answer['tolerance'] = 0.0;
                    continue;
                }
                $parts = preg_split('~\s*(?:±|\+/-|\+-)\s*~u', $answer['text']);
                $answer['value'] = self::number($parts[0] ?? '');
                $answer['tolerance'] = isset($parts[1]) ? self::number($parts[1]) : 0.0;
                if (
                    $answer['value'] === null || $answer['tolerance'] === null || $answer['tolerance'] < 0
                        || count($parts) > 2
                ) {
                    return ['error' => 'worksheet:invalidnumber'];
                }
            }
            unset($answer);
            if (!array_filter($answers, fn(array $a): bool => !$a['wrong'])) {
                return ['error' => 'worksheet:nocorrect'];
            }
            return ['type' => 'numerical', 'answers' => $answers];
        }

        if ($starred) {
            if ($starred !== 1 || count($answers) < 2 || array_filter($answers, fn(array $a): bool => $a['wrong'])) {
                return ['error' => 'worksheet:invalidchoice'];
            }
            return ['type' => 'multichoice', 'answers' => $answers];
        }

        if (!array_filter($answers, fn(array $a): bool => !$a['wrong'])) {
            return ['error' => 'worksheet:nocorrect'];
        }
        // An asterisk inside a text answer is a wildcard; only ~* (every other answer) may use it.
        foreach ($answers as $answer) {
            if (str_contains($answer['text'], '*') && !($answer['wrong'] && $answer['text'] === '*')) {
                return ['error' => 'worksheet:invalidchars'];
            }
        }
        return ['type' => 'shortanswer', 'casesensitive' => $casesensitive, 'answers' => $answers];
    }

    /**
     * A number with decimal point or comma.
     *
     * @param string $text The text.
     * @return float|null
     */
    private static function number(string $text): ?float {
        $text = str_replace(',', '.', trim($text));
        return is_numeric($text) && is_finite((float) $text) ? (float) $text : null;
    }

    /**
     * Escape a text for an answer or feedback of a Cloze question.
     *
     * @param string $text The text.
     * @return string
     */
    private static function cloze_escape(string $text): string {
        return addcslashes($text, '\\}#~/"');
    }

    /**
     * Format a number for the Cloze syntax.
     *
     * @param float $number The number.
     * @return string
     */
    private static function cloze_number(float $number): string {
        return rtrim(rtrim(sprintf('%.10F', $number), '0'), '.');
    }

    /**
     * Cloze syntax of one option: fraction, answer and feedback.
     *
     * @param string $answer Answer in Cloze syntax (already escaped).
     * @param bool $correct Whether the option is correct.
     * @param string $feedback Feedback.
     * @return string
     */
    private static function cloze_option(string $answer, bool $correct, string $feedback): string {
        return ($correct ? '=' : '%0%') . $answer . ($feedback !== '' ? '#' . self::cloze_escape($feedback) : '');
    }

    /**
     * Cloze syntax of a field.
     *
     * @param array $field A field from parse_field().
     * @return string
     */
    private static function cloze_field(array $field): string {
        $options = [];
        switch ($field['type']) {
            case 'numerical':
                foreach ($field['answers'] as $answer) {
                    $value = $answer['value'] === null ? '*'
                        : self::cloze_number($answer['value']) . ':' . self::cloze_number($answer['tolerance']);
                    $options[] = self::cloze_option($value, !$answer['wrong'], $answer['feedback']);
                }
                return '{1:NUMERICAL:' . implode('~', $options) . '}';
            case 'multichoice':
                foreach ($field['answers'] as $answer) {
                    $text = self::cloze_escape($answer['text']);
                    $feedback = $answer['feedback'] !== '' ? '#' . self::cloze_escape($answer['feedback']) : '';
                    $options[] = ($answer['star'] ? '=' : '') . $text . $feedback;
                }
                return '{1:MULTICHOICE:' . implode('~', $options) . '}';
            default:
                // Correct answers first, typical mistakes after them, the catch-all ~* last.
                usort($field['answers'], fn(array $a, array $b): int =>
                    [$a['wrong'], $a['text'] === '*'] <=> [$b['wrong'], $b['text'] === '*']);
                foreach ($field['answers'] as $answer) {
                    $text = $answer['text'] === '*' ? '*' : self::cloze_escape($answer['text']);
                    $options[] = self::cloze_option($text, !$answer['wrong'], $answer['feedback']);
                }
                return '{1:' . ($field['casesensitive'] ? 'SHORTANSWER_C' : 'SHORTANSWER') . ':' . implode('~', $options) . '}';
        }
    }

    /**
     * Check all fields of a worksheet.
     *
     * @param string $html Text of the teacher.
     * @param string $mode Mode.
     * @return array ['fields' => list of parsed fields, 'errors' => list of [field text, error key]]
     */
    private static function check(string $html, string $mode): array {
        $errors = [];
        $fields = [];
        preg_match_all(self::FIELD, $html, $matches);
        foreach ($matches[1] as $inner) {
            $text = self::field_text($inner);
            $field = self::parse_field($text);
            if (!isset($field['error']) && $mode === self::MODE_WORDBANK && !self::is_simple($field)) {
                $field = ['error' => 'worksheet:wordbankfield'];
            }
            if (isset($field['error'])) {
                $errors[] = [$text, $field['error']];
            }
            $fields[] = $field;
        }
        // Braces outside of fields would be read as Cloze syntax.
        if ($mode === self::MODE_TYPE && preg_match('~\{\d*:~', preg_replace(self::FIELD, '', $html))) {
            $errors[] = ['', 'worksheet:clozesyntax'];
        }
        if (!$fields) {
            $errors[] = ['', 'worksheet:nofields'];
        } else if (count($fields) > self::MAX_FIELDS) {
            $errors[] = ['', 'worksheet:toomanyfields'];
        }
        return ['fields' => $fields, 'errors' => $errors];
    }

    /**
     * Whether a field is a single word without variants or feedback (needed for the word bank).
     *
     * @param array $field A parsed field.
     * @return bool
     */
    private static function is_simple(array $field): bool {
        return $field['type'] === 'shortanswer' && count($field['answers']) === 1 && $field['answers'][0]['feedback'] === '';
    }

    /**
     * Check a worksheet; returns the error messages (empty if it is valid).
     *
     * @param string $html Text of the teacher.
     * @param string $mode Mode.
     * @return string[]
     */
    public static function validate(string $html, string $mode): array {
        return self::error_messages(self::check($html, $mode)['errors']);
    }

    /**
     * Turn the text of the teacher into the text of a Cloze question.
     *
     * @param string $html The text of the teacher.
     * @return array ['text' => Cloze text, 'fields' => count, 'errors' => list of [field text, error key]]
     */
    public static function to_cloze(string $html): array {
        $check = self::check($html, self::MODE_TYPE);
        $index = 0;
        $text = preg_replace_callback(self::FIELD, function () use (&$index, $check): string {
            $field = $check['fields'][$index++];
            return isset($field['error']) ? '' : self::cloze_field($field);
        }, $html);
        return ['text' => $text, 'fields' => count($check['fields']), 'errors' => $check['errors']];
    }

    /**
     * Words of a word bank worksheet: each word of the fields once, then the distractors.
     *
     * @param array $fields Parsed simple fields.
     * @param string[] $distractors Distractors.
     * @return string[]
     */
    private static function wordbank_words(array $fields, array $distractors): array {
        $words = array_map(fn(array $field): string => $field['answers'][0]['text'], $fields);
        return array_values(array_unique(array_merge($words, $distractors)));
    }

    /**
     * Error messages for the form.
     *
     * @param array $errors Errors from check().
     * @return string[]
     */
    public static function error_messages(array $errors): array {
        $messages = [];
        foreach ($errors as [$field, $key]) {
            $message = get_string($key, 'mod_learningunit', self::MAX_FIELDS);
            $messages[] = $field !== '' ? '[[' . $field . ']]: ' . $message : $message;
        }
        return $messages;
    }

    /**
     * Moodle XML of the question of a worksheet.
     *
     * @param string $name Question name.
     * @param array $sheet Decoded worksheet (html, mode, distractors).
     * @return string
     * @throws \moodle_exception If the worksheet is not valid.
     */
    public static function question_xml(string $name, array $sheet): string {
        $x = [ai_question_types::class, 'x'];
        $check = self::check($sheet['html'], $sheet['mode']);
        if ($check['errors']) {
            throw new \moodle_exception(
                'worksheet:invalid',
                'mod_learningunit',
                '',
                implode(' ', self::error_messages($check['errors']))
            );
        }
        $hint = '<p>' . s(get_string('worksheet:defaulthint', 'mod_learningunit')) . '</p>';
        if ($sheet['mode'] === self::MODE_WORDBANK) {
            $words = self::wordbank_words($check['fields'], $sheet['distractors']);
            $index = 0;
            $text = preg_replace_callback(self::FIELD, function () use (&$index, $check, $words): string {
                $word = $check['fields'][$index++]['answers'][0]['text'];
                return '[[' . (array_search($word, $words, true) + 1) . ']]';
            }, $sheet['html']);
            $uses = array_count_values(array_map(fn(array $f): string => $f['answers'][0]['text'], $check['fields']));
            $body = "    <shuffleanswers>1</shuffleanswers>\n";
            foreach ($words as $word) {
                // A word that fills several gaps must be draggable more than once.
                $infinite = ($uses[$word] ?? 0) > 1 ? '<infinite/>' : '';
                $body .= '    <dragbox><text>' . $x($word) . "</text><group>1</group>$infinite</dragbox>\n";
            }
            $body .= "    <correctfeedback format=\"html\"><text></text></correctfeedback>\n"
                . "    <partiallycorrectfeedback format=\"html\"><text></text></partiallycorrectfeedback>\n"
                . "    <incorrectfeedback format=\"html\"><text></text></incorrectfeedback>\n";
            $type = 'ddwtos';
        } else {
            $text = self::to_cloze($sheet['html'])['text'];
            $body = '';
            $type = 'cloze';
        }
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n<quiz>\n  <question type=\"$type\">\n"
            . '    <name><text>' . $x($name) . "</text></name>\n"
            . '    <questiontext format="html"><text>' . $x($text) . "</text></questiontext>\n"
            . "    <generalfeedback format=\"html\"><text></text></generalfeedback>\n"
            . "    <defaultgrade>1</defaultgrade>\n    <penalty>0.3333333</penalty>\n    <hidden>0</hidden>\n"
            . $body
            // Number of correct fields is shown, wrong fields are cleared for the next try.
            . '    <hint format="html"><text>' . $x($hint) . "</text><shownumcorrect/><clearwrong/></hint>\n"
            . "  </question>\n</quiz>\n";
    }

    /**
     * The category for worksheets in the question bank of the unit; created on first use.
     *
     * @param \context_module $context The module context.
     * @return \stdClass
     */
    public static function get_question_category(\context_module $context): \stdClass {
        global $DB;
        $name = get_string('worksheet:questioncategory', 'mod_learningunit');
        $category = $DB->get_record('question_categories', ['contextid' => $context->id, 'name' => $name], '*', IGNORE_MULTIPLE);
        return $category ?: question_transfer::create_category($context, $name);
    }

    /**
     * Save a worksheet block and create its question.
     *
     * A new question is only created when the worksheet has changed. The previous
     * question is deleted, or hidden by Moodle if attempts use it.
     *
     * @param content_manager $manager The content manager of the unit.
     * @param \context_module $context The module context.
     * @param \stdClass $course The course.
     * @param int $blockid The worksheet block.
     * @param array $sheet Worksheet: html, mode, distractors.
     * @param string $name Name of the question.
     * @throws \moodle_exception If the text contains invalid fields or the import fails.
     */
    public static function save(
        content_manager $manager,
        \context_module $context,
        \stdClass $course,
        int $blockid,
        array $sheet,
        string $name,
    ): void {
        global $CFG, $DB;
        $block = $manager->get_block($blockid);
        if ($block->type !== block_types::WORKSHEET) {
            throw new \moodle_exception('error:invalidblocktype', 'mod_learningunit');
        }
        $content = self::encode(
            (string) $sheet['html'],
            (string) ($sheet['mode'] ?? self::MODE_TYPE),
            (array) ($sheet['distractors'] ?? [])
        );
        $sheet = self::decode($content);
        $name = trim($name) !== '' ? trim($name) : get_string('blocktype_worksheet', 'mod_learningunit');
        $xml = self::question_xml(\core_text::substr($name, 0, 200), $sheet);

        $references = new question_blocks($context);
        $oldquestionid = $references->get_questionid($blockid);
        // Questions of older versions without "clear wrong fields" in the hint are created again.
        $unchanged = $oldquestionid && self::decode((string) $block->content) == $sheet
            && $DB->record_exists('question_hints', ['questionid' => $oldquestionid, 'clearwrong' => 1]);
        $manager->update_block($blockid, $content, FORMAT_HTML);
        if ($unchanged) {
            return;
        }

        $ids = question_transfer::import_xml($xml, self::get_question_category($context), $course);
        $entryid = $ids ? (int) $DB->get_field('question_versions', 'questionbankentryid', ['questionid' => $ids[0]]) : 0;
        if (!$entryid) {
            throw new \moodle_exception('error:questionimport', 'mod_learningunit', '', '');
        }
        $manager->set_block_question($blockid, $entryid);
        if ($oldquestionid) {
            require_once($CFG->libdir . '/questionlib.php');
            question_delete_question($oldquestionid);
        }
    }

    /**
     * HTML of a worksheet for printing, with empty fields or with the solution.
     *
     * @param string $content Stored block content.
     * @param \context $context Context for filters.
     * @param bool $solution Whether to show the solution.
     * @return string HTML
     */
    public static function print_html(string $content, \context $context, bool $solution): string {
        $sheet = self::decode($content);
        $check = self::check($sheet['html'], $sheet['mode']);
        $replacements = [];
        $index = 0;
        $html = preg_replace_callback(self::FIELD, function () use (&$index, &$replacements, $check, $solution): string {
            $field = $check['fields'][$index];
            $token = 'LUPRINTFIELD' . $index . 'X';
            $replacements[$token] = self::print_field($field, $solution);
            $index++;
            return $token;
        }, $sheet['html']);
        // The text of the teacher is filtered like any other content; the fields are inserted afterwards.
        $html = format_text($html, FORMAT_HTML, ['context' => $context, 'noclean' => false]);
        $html = strtr($html, $replacements);
        if ($sheet['mode'] === self::MODE_WORDBANK && !array_filter($check['fields'], fn($f): bool => isset($f['error']))) {
            $words = self::wordbank_words($check['fields'], $sheet['distractors']);
            \core_collator::asort($words);
            $items = array_map(fn(string $word): string => \html_writer::span(s($word), 'mod-learningunit-print-word'), $words);
            $html = \html_writer::div(
                \html_writer::tag('strong', get_string('worksheet:wordbank', 'mod_learningunit')) . ' ' . implode(' ', $items),
                'mod-learningunit-print-wordbank'
            ) . $html;
        }
        return $html;
    }

    /**
     * HTML of one field for printing.
     *
     * @param array $field A parsed field.
     * @param bool $solution Whether to show the solution.
     * @return string HTML
     */
    private static function print_field(array $field, bool $solution): string {
        if (isset($field['error'])) {
            return \html_writer::span('?', 'mod-learningunit-print-blank');
        }
        $correct = array_values(array_filter($field['answers'], fn(array $a): bool => !$a['wrong']
            && ($field['type'] !== 'multichoice' || $a['star'])));
        if ($field['type'] === 'multichoice' && !$solution) {
            $options = array_map(fn(array $a): string => '☐ ' . s($a['text']), $field['answers']);
            return \html_writer::span('( ' . implode('  ', $options) . ' )', 'mod-learningunit-print-choice');
        }
        $first = $correct[0];
        if ($field['type'] === 'numerical') {
            $tolerance = $first['tolerance'] > 0 ? ' ± ' . format_float($first['tolerance'], -1) : '';
            $answer = format_float($first['value'], -1) . $tolerance;
        } else {
            $answer = $first['text'];
        }
        if ($solution) {
            return \html_writer::span(s($answer), 'mod-learningunit-print-solution');
        }
        $size = max(6, min(30, \core_text::strlen($answer) + 4));
        return \html_writer::span(str_repeat("\u{00A0}", $size * 2), 'mod-learningunit-print-blank');
    }
}
