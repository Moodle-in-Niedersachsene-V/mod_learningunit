<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_learningunit\local;

use question_attempt;

/**
 * Marks right and wrong fields of a cloze or word bank question while learners may try again.
 *
 * The interactive behaviour hides the correctness of each field until the question is
 * finished. For worksheets learners need to see which fields are already right, so this
 * class adds marks, icons and the field feedback to the rendered question.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_feedback {
    /**
     * Adds field marks to the html of a question in the try again state.
     *
     * @param string $html rendered question
     * @param question_attempt $qa question attempt
     * @return string html
     */
    public static function decorate(string $html, question_attempt $qa): string {
        $behaviour = $qa->get_behaviour();
        if (!$behaviour instanceof \qbehaviour_interactive || !$behaviour->is_try_again_state()) {
            return $html;
        }
        $question = $qa->get_question();
        if ($question instanceof \qtype_multianswer_question) {
            return self::decorate_cloze($html, $qa, $question);
        }
        if ($question instanceof \qtype_ddwtos_question) {
            return self::decorate_wordbank($html, $qa, $question);
        }
        return $html;
    }

    /**
     * Marks the fields of a cloze question.
     *
     * @param string $html rendered question
     * @param question_attempt $qa question attempt
     * @param \qtype_multianswer_question $question question
     * @return string html
     */
    private static function decorate_cloze(string $html, question_attempt $qa, \qtype_multianswer_question $question): string {
        foreach ($question->subquestions as $index => $subq) {
            $fieldname = 'sub' . $index . '_answer';
            $response = $qa->get_last_qt_var($fieldname);
            [$fraction, $feedback] = self::grade_field($qa, $subq, $response);
            $id = $qa->get_qt_field_name($fieldname);
            $mark = self::mark_html($fraction, $feedback);
            $pattern = '~<(input|select)\b[^>]*\bid="' . preg_quote(s($id), '~') . '"[^>]*>~';
            if (!preg_match($pattern, $html, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $tag = self::add_class($match[0][0], self::css_class($fraction));
            $start = $match[0][1];
            $end = $start + strlen($match[0][0]);
            if ($match[1][0] === 'select') {
                $close = strpos($html, '</select>', $end);
                if ($close === false) {
                    continue;
                }
                $close += strlen('</select>');
                $html = substr($html, 0, $start) . $tag . substr($html, $end, $close - $end) . $mark . substr($html, $close);
            } else {
                $html = substr($html, 0, $start) . $tag . $mark . substr($html, $end);
            }
        }
        return $html;
    }

    /**
     * Marks the gaps of a drag and drop into text question.
     *
     * @param string $html rendered question
     * @param question_attempt $qa question attempt
     * @param \qtype_ddwtos_question $question question
     * @return string html
     */
    private static function decorate_wordbank(string $html, question_attempt $qa, \qtype_ddwtos_question $question): string {
        $response = $qa->get_last_qt_data();
        foreach (array_keys($question->places) as $place) {
            $fieldname = $question->field($place);
            $right = array_key_exists($fieldname, $response)
                && (string) $response[$fieldname] === (string) $question->get_right_choice_for($place);
            $fraction = $right ? 1.0 : 0.0;
            $pattern = '~<span class="place' . (int) $place . ' drop[^"]*"[^>]*>.*?</span></span>~s';
            $html = preg_replace_callback($pattern, function (array $match) use ($fraction): string {
                return self::add_class($match[0], self::css_class($fraction)) . self::mark_html($fraction, '');
            }, $html, 1);
        }
        return $html;
    }

    /**
     * Grades one field of a cloze question.
     *
     * @param question_attempt $qa question attempt
     * @param \question_graded_automatically $subq sub question
     * @param string|null $response learner response
     * @return array fraction and feedback html
     */
    public static function grade_field(question_attempt $qa, \question_graded_automatically $subq, ?string $response): array {
        if ($response === null || trim($response) === '') {
            return [0.0, ''];
        }
        $answer = null;
        if ($subq instanceof \qtype_shortanswer_question) {
            $answer = $subq->get_matching_answer(['answer' => $response]);
        } else if ($subq instanceof \qtype_numerical_question) {
            [$value] = $subq->ap->apply_units($response, '');
            $answer = $value === null ? null : $subq->get_matching_answer($value, 1);
        } else if ($subq instanceof \qtype_multichoice_single_question) {
            foreach ($subq->get_order($qa) as $value => $ansid) {
                if ($subq->is_choice_selected($response, $value)) {
                    $answer = $subq->answers[$ansid];
                }
            }
        }
        $fraction = $answer ? (float) $answer->fraction : 0.0;
        $feedback = '';
        if ($answer && trim(strip_tags((string) $answer->feedback)) !== '') {
            $feedback = $subq->format_text(
                $answer->feedback,
                $answer->feedbackformat,
                $qa,
                'question',
                'answerfeedback',
                $answer->id
            );
        } else if ($fraction < 1 && $subq instanceof \qtype_shortanswer_question && !empty($subq->usecase)) {
            foreach ($subq->answers as $candidate) {
                $same = \core_text::strtolower(trim($candidate->answer)) === \core_text::strtolower(trim($response));
                if ((float) $candidate->fraction >= 1 && $same) {
                    $feedback = s(get_string('worksheet:checkcase', 'mod_learningunit'));
                    break;
                }
            }
        }
        return [$fraction, $feedback];
    }

    /**
     * Css class for a field.
     *
     * @param float $fraction fraction
     * @return string class
     */
    private static function css_class(float $fraction): string {
        return $fraction >= 1 ? 'mod-learningunit-fieldright' : 'mod-learningunit-fieldwrong';
    }

    /**
     * Icon and feedback shown after a field.
     *
     * @param float $fraction fraction
     * @param string $feedback feedback html
     * @return string html
     */
    private static function mark_html(float $fraction, string $feedback): string {
        global $OUTPUT;
        $state = $fraction >= 1 ? 'correct' : 'incorrect';
        $html = $OUTPUT->pix_icon('i/grade_' . $state, get_string($state, 'question'), 'moodle', ['class' => 'ms-1']);
        if ($feedback !== '') {
            $html .= \html_writer::span($feedback, 'mod-learningunit-fieldfeedback mod-learningunit-field' . $state);
        }
        return $html;
    }

    /**
     * Adds a class to the first tag of an html snippet.
     *
     * @param string $tag html starting with a tag
     * @param string $class class to add
     * @return string html
     */
    private static function add_class(string $tag, string $class): string {
        $end = strpos($tag, '>');
        $head = substr($tag, 0, $end);
        if (preg_match('~\bclass="~', $head)) {
            $head = preg_replace('~\bclass="~', 'class="' . $class . ' ', $head, 1);
        } else {
            $head = preg_replace('~^<(\w+)~', '<$1 class="' . $class . '"', $head, 1);
        }
        return $head . substr($tag, $end);
    }
}
