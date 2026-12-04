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
 * The teacher writes the text in the editor and marks fields with double
 * square brackets:
 *
 * - [[answer]] or [[answer|variant]]: text field, every variant is accepted;
 * - [[#3,5]] or [[#3,5±0,1]]: number, optionally with tolerance;
 * - [[Berlin|*Paris|Rome]]: drop-down list, the star marks the correct option.
 *
 * On saving, the text becomes a Cloze question (qtype_multianswer) in the
 * question bank of the unit. The block keeps the text of the teacher and is
 * linked to the question, so attempts, grading, rules, backup and export work
 * like for question blocks.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class worksheet {
    /** @var string Pattern of a field. */
    private const FIELD = '~\[\[(.*?)\]\]~s';

    /** @var int Maximum number of fields of a worksheet. */
    public const MAX_FIELDS = 30;

    /** @var int Maximum length of an answer. */
    private const MAX_ANSWER = 100;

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
     * Number of fields in a worksheet text.
     *
     * @param string $html The text of the teacher.
     * @return int
     */
    public static function count_fields(string $html): int {
        return preg_match_all(self::FIELD, $html);
    }

    /**
     * Short plain text of a worksheet with fields shown as gaps.
     *
     * @param string $html The text of the teacher.
     * @return string
     */
    public static function preview_text(string $html): string {
        return trim(html_to_text(preg_replace(self::FIELD, ' ___ ', $html), 0, false));
    }

    /**
     * Read one field.
     *
     * @param string $text Plain text of the field.
     * @return array Field with type (shortanswer, numerical, multichoice) and data; error key on failure.
     */
    public static function parse_field(string $text): array {
        if ($text === '') {
            return ['error' => 'worksheet:emptyfield'];
        }
        if (preg_match('~[<>{}]|\[|\]~u', $text)) {
            return ['error' => 'worksheet:invalidchars'];
        }
        if (str_starts_with($text, '#')) {
            $parts = preg_split('~\s*(?:±|\+/-|\+-)\s*~u', trim(substr($text, 1)));
            $value = self::number($parts[0] ?? '');
            $tolerance = isset($parts[1]) ? self::number($parts[1]) : 0.0;
            if ($value === null || $tolerance === null || $tolerance < 0 || count($parts) > 2) {
                return ['error' => 'worksheet:invalidnumber'];
            }
            return ['type' => 'numerical', 'value' => $value, 'tolerance' => $tolerance];
        }
        $options = array_values(array_filter(array_map('trim', explode('|', $text)), fn(string $o): bool => $o !== ''));
        foreach ($options as $option) {
            if (\core_text::strlen($option) > self::MAX_ANSWER) {
                return ['error' => 'worksheet:toolong'];
            }
        }
        $correct = array_filter($options, fn(string $option): bool => str_starts_with($option, '*'));
        if ($correct) {
            if (count($correct) !== 1 || count($options) < 2) {
                return ['error' => 'worksheet:invalidchoice'];
            }
            $choices = [];
            foreach ($options as $option) {
                $choices[] = ['text' => ltrim(substr($option, str_starts_with($option, '*') ? 1 : 0)),
                    'correct' => str_starts_with($option, '*')];
            }
            if (in_array('', array_column($choices, 'text'), true)) {
                return ['error' => 'worksheet:emptyfield'];
            }
            return ['type' => 'multichoice', 'choices' => $choices];
        }
        return ['type' => 'shortanswer', 'answers' => array_values(array_unique($options))];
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
     * Escape a text for an answer of a Cloze question.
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
     * Cloze syntax of a field.
     *
     * @param array $field A field from parse_field().
     * @return string
     */
    private static function cloze_field(array $field): string {
        switch ($field['type']) {
            case 'numerical':
                return '{1:NUMERICAL:=' . self::cloze_number($field['value']) . ':' . self::cloze_number($field['tolerance']) . '}';
            case 'multichoice':
                $choices = array_map(
                    fn(array $choice): string => ($choice['correct'] ? '=' : '') . self::cloze_escape($choice['text']),
                    $field['choices']
                );
                return '{1:MULTICHOICE:' . implode('~', $choices) . '}';
            default:
                return '{1:SHORTANSWER:' . implode('~', array_map(
                    fn(string $answer): string => '=' . self::cloze_escape($answer),
                    $field['answers']
                )) . '}';
        }
    }

    /**
     * Turn the text of the teacher into the text of a Cloze question.
     *
     * @param string $html The text of the teacher.
     * @return array ['text' => Cloze text, 'fields' => count, 'errors' => list of [field text, error key]]
     */
    public static function to_cloze(string $html): array {
        $errors = [];
        $count = 0;
        $text = preg_replace_callback(self::FIELD, function (array $match) use (&$errors, &$count): string {
            $count++;
            $fieldtext = self::field_text($match[1]);
            $field = self::parse_field($fieldtext);
            if (isset($field['error'])) {
                $errors[] = [$fieldtext, $field['error']];
                return '';
            }
            return self::cloze_field($field);
        }, $html);
        // Braces outside of fields would be read as Cloze syntax.
        if (preg_match('~\{\d*:~', preg_replace(self::FIELD, '', $html))) {
            $errors[] = ['', 'worksheet:clozesyntax'];
        }
        if ($count === 0) {
            $errors[] = ['', 'worksheet:nofields'];
        } else if ($count > self::MAX_FIELDS) {
            $errors[] = ['', 'worksheet:toomanyfields'];
        }
        return ['text' => $text, 'fields' => $count, 'errors' => $errors];
    }

    /**
     * Error messages for the form.
     *
     * @param array $errors Errors from to_cloze().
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
     * Moodle XML of the Cloze question of a worksheet.
     *
     * @param string $name Question name.
     * @param string $clozetext Text from to_cloze().
     * @return string
     */
    public static function question_xml(string $name, string $clozetext): string {
        $x = [ai_question_types::class, 'x'];
        $hint = '<p>' . s(get_string('worksheet:defaulthint', 'mod_learningunit')) . '</p>';
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n<quiz>\n  <question type=\"cloze\">\n"
            . '    <name><text>' . $x($name) . "</text></name>\n"
            . '    <questiontext format="html"><text>' . $x($clozetext) . "</text></questiontext>\n"
            . "    <generalfeedback format=\"html\"><text></text></generalfeedback>\n"
            . "    <penalty>0.3333333</penalty>\n    <hidden>0</hidden>\n"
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
     * Save the text of a worksheet block and create its question.
     *
     * A new question is only created when the fields or the text have changed.
     * The previous question is deleted, or hidden by Moodle if attempts use it.
     *
     * @param content_manager $manager The content manager of the unit.
     * @param \context_module $context The module context.
     * @param \stdClass $course The course.
     * @param int $blockid The worksheet block.
     * @param string $html The text of the teacher.
     * @param string $name Name of the question.
     * @throws \moodle_exception If the text contains invalid fields or the import fails.
     */
    public static function save(
        content_manager $manager,
        \context_module $context,
        \stdClass $course,
        int $blockid,
        string $html,
        string $name,
    ): void {
        global $CFG, $DB;
        $block = $manager->get_block($blockid);
        if ($block->type !== block_types::WORKSHEET) {
            throw new \moodle_exception('error:invalidblocktype', 'mod_learningunit');
        }
        $cloze = self::to_cloze($html);
        if ($cloze['errors']) {
            throw new \moodle_exception(
                'worksheet:invalid',
                'mod_learningunit',
                '',
                implode(' ', self::error_messages($cloze['errors']))
            );
        }
        $references = new question_blocks($context);
        $oldquestionid = $references->get_questionid($blockid);
        // Questions from older versions without "clear wrong fields" in the hint are created again.
        $unchanged = $oldquestionid && $block->content === $html
            && $DB->record_exists('question_hints', ['questionid' => $oldquestionid, 'clearwrong' => 1]);
        $manager->update_block($blockid, $html, FORMAT_HTML);
        if ($unchanged) {
            return;
        }

        $name = trim($name) !== '' ? trim($name) : get_string('blocktype_worksheet', 'mod_learningunit');
        $xml = self::question_xml(\core_text::substr($name, 0, 200), $cloze['text']);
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
}
