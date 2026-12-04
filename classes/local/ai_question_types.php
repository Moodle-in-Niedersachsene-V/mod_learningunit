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
 * Question types that the AI may create, with prompt format, check, preview and Moodle XML.
 *
 * The AI answers in a small JSON format per type. Every value is checked and
 * kept as plain text; it is escaped when the Moodle XML is written. Types from
 * add-on plugins are only offered when the plugin is installed.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_question_types {
    /** @var string[] Supported types in the order they are offered. */
    public const TYPES = [
        'multichoice', 'multichoiceset', 'truefalse', 'mtf', 'matrix', 'shortanswer', 'numerical', 'stack',
        'match', 'ddmatch', 'ordering', 'gapfill', 'gapselect', 'ddwtos',
    ];

    /** @var string[] Types with gaps written as [word] in the text. */
    private const GAP_TYPES = ['gapfill', 'gapselect', 'ddwtos'];

    /** @var string[] Types without hints and combined feedback in their XML import. */
    private const SIMPLE_TYPES = ['truefalse', 'mtf', 'matrix'];

    /** @var string Maxima that STACK questions written by the AI must not contain (STACK checks again on import). */
    private const MAXIMA_FORBIDDEN = '~(\?|:lisp|\b(system|load|batch\w*|writefile|open[arw]\w*|with_stdout|save|stringout|'
        . 'compile\w*|translate\w*|kill|remvalue|declare|run_testsuite|setup_\w+)\b)~i';

    /** @var string Common fields of every question in the prompt. */
    private const COMMON = '"name": "short title", "text": "question", "hint": "hint", "feedback": "explanation"';

    /**
     * Description of the JSON format of a type for the prompt.
     *
     * @param string $type Question type.
     * @return string|null
     */
    public static function prompt_format(string $type): ?string {
        $common = self::COMMON;
        $gaps = '"text": "A sentence with [gap] words in [square] brackets"';
        return match ($type) {
            'multichoice' => '{"type": "multichoice", ' . $common . ', "answers": [{"text": "answer", "correct": true, '
                . '"feedback": "why"}]} – 3 to 5 answers, at least one correct and at least one wrong',
            'multichoiceset' => '{"type": "multichoiceset", ' . $common . ', "answers": [{"text": "answer", "correct": true, '
                . '"feedback": "why"}]} – all-or-nothing multiple choice: 4 to 6 answers, two or more correct, at least one wrong',
            'truefalse' => '{"type": "truefalse", "name": "short title", "text": "statement", "correct": true, '
                . '"feedback": "explanation"}',
            'mtf' => '{"type": "mtf", ' . $common . ', "statements": [{"text": "statement", "correct": true, '
                . '"feedback": "why"}]} – 3 to 6 statements, each true or false',
            'matrix' => '{"type": "matrix", ' . $common . ', "statements": [{"text": "statement", "correct": true, '
                . '"feedback": "why"}]} – Kprim: exactly 4 statements, each true or false',
            'shortanswer' => '{"type": "shortanswer", ' . $common . ', "answers": ["accepted answer", "accepted variant"]}'
                . ' – the answer must be one or two words',
            'numerical' => '{"type": "numerical", ' . $common . ', "answer": 42.5, "tolerance": 0.5}'
                . ' – the answer is one number; name the unit in the question text',
            'stack' => '{"type": "stack", "name": "short title", "text": "question in plain text, values of variables as '
                . '{@a@}, formulas as \\\\(LaTeX\\\\)", "variables": "Maxima question variables that define the model answer '
                . 'ta1, for example a:rand(5)+2; ta1:expand((x+a)^2);", "hint": "hint", "feedback": "worked solution"}'
                . ' – STACK: one algebraic answer that is compared with ta1 by algebraic equivalence; use only standard '
                . 'Maxima functions and do not write input or feedback tags',
            'match' => '{"type": "match", ' . $common . ', "pairs": [{"left": "term", "right": "matching term"}], '
                . '"distractors": ["wrong right side"]} – 3 to 6 pairs, all right sides different, 0 to 2 distractors',
            'ddmatch' => '{"type": "ddmatch", ' . $common . ', "pairs": [{"left": "term", "right": "matching term"}]}'
                . ' – drag and drop matching: 3 to 6 pairs, all right sides different',
            'ordering' => '{"type": "ordering", ' . $common . ', "items": ["first", "second", "third"]}'
                . ' – 3 to 8 short items in the correct order',
            'gapfill' => '{"type": "gapfill", "name": "short title", ' . $gaps . ', "hint": "hint", "feedback": "explanation"}'
                . ' – one to four gaps, each gap one word or number',
            'gapselect' => '{"type": "gapselect", "name": "short title", ' . $gaps . ', "distractors": ["wrong word"], '
                . '"hint": "hint", "feedback": "explanation"} – select from a list: one to four gaps, 1 to 4 distractors',
            'ddwtos' => '{"type": "ddwtos", "name": "short title", ' . $gaps . ', "distractors": ["wrong word"], '
                . '"hint": "hint", "feedback": "explanation"} – drag words into the text: one to four gaps, 1 to 4 distractors',
            default => null,
        };
    }

    /**
     * Plain text value from the answer of the AI.
     *
     * @param mixed $value The value.
     * @param int $maxlength Maximum length.
     * @return string
     */
    public static function plain($value, int $maxlength): string {
        if (!is_scalar($value) || is_bool($value)) {
            return '';
        }
        $value = trim(preg_replace('~\s+~u', ' ', strip_tags((string) $value)));
        return \core_text::substr($value, 0, $maxlength);
    }

    /**
     * Distinct plain texts from a list.
     *
     * @param mixed $list The list.
     * @param int $maxlength Maximum length of each text.
     * @return string[]
     */
    private static function plain_list($list, int $maxlength): array {
        $texts = [];
        foreach (is_array($list) ? $list : [] as $value) {
            $text = self::plain(is_array($value) ? ($value['text'] ?? '') : $value, $maxlength);
            if ($text !== '' && !in_array($text, $texts, true)) {
                $texts[] = $text;
            }
        }
        return $texts;
    }

    /**
     * Check the type specific part of a question; null if it cannot be used.
     *
     * @param array $item The question from the answer of the AI.
     * @param array $question The checked common fields (type, name, text, hint, feedback).
     * @return array|null
     */
    public static function normalise(array $item, array $question): ?array {
        $type = $question['type'];
        switch ($type) {
            case 'truefalse':
                if (!is_bool($item['correct'] ?? null)) {
                    return null;
                }
                $question['correct'] = $item['correct'];
                return $question;

            case 'multichoice':
            case 'multichoiceset':
                $answers = [];
                foreach ((array) ($item['answers'] ?? []) as $answer) {
                    $text = is_array($answer) ? self::plain($answer['text'] ?? '', 500) : '';
                    if ($text !== '') {
                        $answers[] = [
                            'text' => $text,
                            'correct' => !empty($answer['correct']),
                            'feedback' => self::plain($answer['feedback'] ?? '', 500),
                        ];
                    }
                }
                $correct = count(array_filter($answers, fn(array $answer): bool => $answer['correct']));
                if (count($answers) < 2 || count($answers) > 6 || $correct < 1 || $correct === count($answers)) {
                    return null;
                }
                $question['answers'] = $answers;
                return $question;

            case 'mtf':
            case 'matrix':
                $statements = [];
                foreach ((array) ($item['statements'] ?? []) as $statement) {
                    $text = is_array($statement) ? self::plain($statement['text'] ?? '', 500) : '';
                    if ($text === '' || !is_bool($statement['correct'] ?? null)) {
                        return null;
                    }
                    $statements[] = [
                        'text' => $text,
                        'correct' => $statement['correct'],
                        'feedback' => self::plain($statement['feedback'] ?? '', 500),
                    ];
                }
                $count = count($statements);
                if ($type === 'matrix' ? $count !== 4 : ($count < 2 || $count > 8)) {
                    return null;
                }
                $question['statements'] = $statements;
                return $question;

            case 'shortanswer':
                // An asterisk is a wildcard in short answer questions.
                $answers = array_values(array_filter(array_map(
                    fn(string $answer): string => trim(str_replace('*', '', $answer)),
                    self::plain_list($item['answers'] ?? [], 100)
                )));
                if (!$answers || count($answers) > 5) {
                    return null;
                }
                $question['answers'] = array_values(array_unique($answers));
                return $question;

            case 'numerical':
                $answer = self::number($item['answer'] ?? null);
                $tolerance = self::number($item['tolerance'] ?? 0);
                if ($answer === null || $tolerance === null || $tolerance < 0) {
                    return null;
                }
                $question['answer'] = $answer;
                $question['tolerance'] = $tolerance;
                return $question;

            case 'stack':
                $variables = trim((string) (is_scalar($item['variables'] ?? null) ? $item['variables'] : ''));
                // Maxima in the text is only inside {@...@} and {#...#}.
                preg_match_all('~\{[@#](.*?)[@#]\}~s', $question['text'], $castext);
                $maxima = $variables . ' ' . implode(' ', $castext[1]);
                $valid = $variables !== '' && \core_text::strlen($variables) <= 2000
                    && preg_match('~(^|[;\s])ta1\s*:~', $variables)
                    && !preg_match(self::MAXIMA_FORBIDDEN, $maxima)
                    && !str_contains($question['text'], '[[');
                if (!$valid) {
                    return null;
                }
                $question['variables'] = $variables;
                return $question;

            case 'match':
            case 'ddmatch':
                $pairs = [];
                $rights = [];
                foreach ((array) ($item['pairs'] ?? []) as $pair) {
                    $left = is_array($pair) ? self::plain($pair['left'] ?? '', 300) : '';
                    $right = is_array($pair) ? self::plain($pair['right'] ?? '', 100) : '';
                    if ($left === '' || $right === '' || in_array($right, $rights, true)) {
                        return null;
                    }
                    $pairs[] = ['left' => $left, 'right' => $right];
                    $rights[] = $right;
                }
                if (count($pairs) < 2 || count($pairs) > 8) {
                    return null;
                }
                $question['pairs'] = $pairs;
                $question['distractors'] = $type === 'match'
                    ? array_slice(array_values(array_diff(self::plain_list($item['distractors'] ?? [], 100), $rights)), 0, 3)
                    : [];
                return $question;

            case 'ordering':
                $items = self::plain_list($item['items'] ?? [], 200);
                if (count($items) < 3 || count($items) > 8 || count($items) !== count((array) ($item['items'] ?? []))) {
                    return null;
                }
                $question['items'] = $items;
                return $question;

            case 'gapfill':
            case 'gapselect':
            case 'ddwtos':
                $text = $question['text'];
                if (!preg_match_all('~\[([^\[\]]+)\]~u', $text, $matches) || count($matches[1]) > 6) {
                    return null;
                }
                // Brackets must be balanced, otherwise the gaps are ambiguous.
                if (substr_count($text, '[') !== count($matches[1]) || substr_count($text, ']') !== count($matches[1])) {
                    return null;
                }
                $question['answers'] = array_map('trim', $matches[1]);
                if ($type !== 'gapfill') {
                    $distractors = array_values(array_diff(
                        self::plain_list($item['distractors'] ?? [], 100),
                        $question['answers']
                    ));
                    $question['distractors'] = array_slice($distractors, 0, 4);
                }
                return $question;
        }
        return null;
    }

    /**
     * A finite number from the answer of the AI, also with a decimal comma.
     *
     * @param mixed $value The value.
     * @return float|null
     */
    private static function number($value): ?float {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        if (!is_numeric($value) || !is_finite((float) $value)) {
            return null;
        }
        return (float) $value;
    }

    /**
     * Whether the type marks gaps in the text with square brackets.
     *
     * @param string $type Question type.
     * @return bool
     */
    public static function has_gaps(string $type): bool {
        return in_array($type, self::GAP_TYPES, true);
    }

    /**
     * Escaped HTML list items that show the answers of a question in the review.
     *
     * @param array $question A checked question.
     * @return string[]
     */
    public static function preview_items(array $question): array {
        $items = [];
        $true = get_string('true', 'qtype_truefalse');
        $false = get_string('false', 'qtype_truefalse');
        switch ($question['type']) {
            case 'truefalse':
                $items[] = get_string('ai:correctanswer', 'mod_learningunit', $question['correct'] ? $true : $false);
                break;
            case 'multichoice':
            case 'multichoiceset':
                foreach ($question['answers'] as $answer) {
                    $feedback = $answer['feedback'] !== '' ? ' – ' . \html_writer::tag('em', s($answer['feedback'])) : '';
                    $items[] = ($answer['correct'] ? '✔ ' : '✘ ') . s($answer['text']) . $feedback;
                }
                break;
            case 'mtf':
            case 'matrix':
                foreach ($question['statements'] as $statement) {
                    $items[] = ($statement['correct'] ? '✔ ' . $true : '✘ ' . $false) . ': ' . s($statement['text']);
                }
                break;
            case 'shortanswer':
                $items[] = get_string('ai:acceptedanswers', 'mod_learningunit', s(implode(' | ', $question['answers'])));
                break;
            case 'numerical':
                $a = (object) [
                    'answer' => format_float($question['answer'], -1),
                    'tolerance' => format_float($question['tolerance'], -1),
                ];
                $items[] = get_string('ai:numericalanswer', 'mod_learningunit', $a);
                break;
            case 'match':
            case 'ddmatch':
                foreach ($question['pairs'] as $pair) {
                    $items[] = s($pair['left']) . ' → ' . s($pair['right']);
                }
                break;
            case 'ordering':
                $items[] = s(implode(' → ', $question['items']));
                break;
            case 'stack':
                $label = get_string('ai:stackvariables', 'mod_learningunit');
                $items[] = $label . \html_writer::tag('pre', s($question['variables']));
                $items[] = get_string('ai:stackcheck', 'mod_learningunit');
                break;
        }
        if (!empty($question['distractors'])) {
            $items[] = get_string('ai:distractors', 'mod_learningunit', s(implode(' | ', $question['distractors'])));
        }
        return $items;
    }

    /**
     * Escape a value for XML.
     *
     * @param string $value The value.
     * @return string
     */
    public static function x(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /**
     * XML of a text element; the plain text is escaped as HTML and wrapped in a paragraph.
     *
     * @param string $tag Element name.
     * @param string $plain Plain text.
     * @param string $indent Indentation.
     * @return string
     */
    public static function html_text(string $tag, string $plain, string $indent = '    '): string {
        $html = $plain === '' ? '' : '<p>' . s($plain) . '</p>';
        return "$indent<$tag format=\"html\"><text>" . self::x($html) . "</text></$tag>\n";
    }

    /**
     * Question text as HTML for the XML; gaps of drag and select types become [[n]].
     *
     * @param array $question A checked question.
     * @return string HTML
     */
    public static function question_html(array $question): string {
        $html = '<p>' . s($question['text']) . '</p>';
        if ($question['type'] === 'stack') {
            $html .= '<p>[[input:ans1]] [[validation:ans1]]</p>';
        }
        if ($question['type'] === 'gapselect' || $question['type'] === 'ddwtos') {
            $choices = self::choices($question);
            $gap = 0;
            $html = preg_replace_callback('~\[[^\[\]]+\]~u', function () use (&$gap, $question, $choices): string {
                $number = array_search($question['answers'][$gap], $choices, true) + 1;
                $gap++;
                return '[[' . $number . ']]';
            }, $html);
        }
        return $html;
    }

    /**
     * Choices of a select or drag question: each correct word once, then the distractors.
     *
     * @param array $question A checked question.
     * @return string[]
     */
    private static function choices(array $question): array {
        return array_values(array_unique(array_merge($question['answers'], $question['distractors'] ?? [])));
    }

    /**
     * The type specific part of the Moodle XML of a question.
     *
     * @param array $question A checked question.
     * @return string
     */
    public static function xml_body(array $question): string {
        $x = [self::class, 'x'];
        $xml = '';
        switch ($question['type']) {
            case 'truefalse':
                foreach (['true', 'false'] as $value) {
                    $fraction = ($value === 'true') === $question['correct'] ? 100 : 0;
                    $xml .= "    <answer fraction=\"$fraction\" format=\"moodle_auto_format\"><text>$value</text>"
                        . "<feedback format=\"html\"><text></text></feedback></answer>\n";
                }
                break;

            case 'multichoice':
            case 'multichoiceset':
                $correct = count(array_filter($question['answers'], fn(array $answer): bool => $answer['correct']));
                $wrong = count($question['answers']) - $correct;
                $single = $question['type'] === 'multichoice' && $correct === 1;
                if ($question['type'] === 'multichoice') {
                    $xml .= '    <single>' . ($single ? 'true' : 'false') . "</single>\n";
                    $xml .= "    <showstandardinstruction>0</showstandardinstruction>\n";
                }
                $xml .= "    <shuffleanswers>true</shuffleanswers>\n    <answernumbering>abc</answernumbering>\n";
                foreach ($question['answers'] as $answer) {
                    if ($answer['correct']) {
                        $fraction = $single ? 100 : round(100 / $correct, 5);
                    } else {
                        $fraction = ($single || $question['type'] === 'multichoiceset') ? 0 : -round(100 / $wrong, 5);
                    }
                    $xml .= "    <answer fraction=\"$fraction\" format=\"html\">\n";
                    $xml .= '      <text>' . $x(s($answer['text'])) . "</text>\n";
                    $xml .= '      <feedback format="html"><text>' . $x(s($answer['feedback'])) . "</text></feedback>\n";
                    $xml .= "    </answer>\n";
                }
                break;

            case 'mtf':
                $count = count($question['statements']);
                $xml .= "    <scoringmethod><text>subpoints</text></scoringmethod>\n";
                $xml .= "    <shuffleanswers>true</shuffleanswers>\n    <numberofrows>$count</numberofrows>\n";
                $xml .= "    <numberofcolumns>2</numberofcolumns>\n    <answernumbering>none</answernumbering>\n";
                $xml .= "    <deduction>0</deduction>\n";
                foreach ($question['statements'] as $index => $statement) {
                    $number = $index + 1;
                    $xml .= "    <row number=\"$number\">\n";
                    $xml .= self::html_text('optiontext', $statement['text'], '      ');
                    $xml .= self::html_text('feedbacktext', $statement['feedback'], '      ');
                    $xml .= "    </row>\n";
                }
                foreach ([1 => 'true', 2 => 'false'] as $number => $key) {
                    $xml .= "    <column number=\"$number\"><responsetext format=\"moodle_auto_format\"><text>"
                        . $x(get_string($key, 'qtype_truefalse')) . "</text></responsetext></column>\n";
                }
                foreach ($question['statements'] as $index => $statement) {
                    $number = $index + 1;
                    foreach ([1 => true, 2 => false] as $column => $value) {
                        $weight = $statement['correct'] === $value ? '1.000' : '0.000';
                        $xml .= "    <weight rownumber=\"$number\" columnnumber=\"$column\"><value>$weight</value></weight>\n";
                    }
                }
                break;

            case 'matrix':
                $xml .= "    <grademethod>kprime</grademethod>\n    <multiple>false</multiple>\n";
                $xml .= "    <shuffleanswers>true</shuffleanswers>\n    <usedndui>false</usedndui>\n";
                foreach ($question['statements'] as $statement) {
                    $xml .= '    <row><shorttext>' . $x($statement['text']) . "</shorttext>\n";
                    $xml .= self::html_text('description', '', '      ');
                    $xml .= self::html_text('feedback', $statement['feedback'], '      ');
                    $xml .= "    </row>\n";
                }
                foreach (['true', 'false'] as $key) {
                    $xml .= '    <col><shorttext>' . $x(get_string($key, 'qtype_truefalse')) . "</shorttext>\n";
                    $xml .= self::html_text('description', '', '      ') . "    </col>\n";
                }
                foreach ($question['statements'] as $statement) {
                    $xml .= '    <weights-of-row><weight-of-col>' . ($statement['correct'] ? 1 : 0) . '</weight-of-col>'
                        . '<weight-of-col>' . ($statement['correct'] ? 0 : 1) . "</weight-of-col></weights-of-row>\n";
                }
                break;

            case 'shortanswer':
                $xml .= "    <usecase>0</usecase>\n";
                foreach ($question['answers'] as $answer) {
                    $xml .= '    <answer fraction="100" format="moodle_auto_format"><text>' . $x($answer) . '</text>'
                        . "<feedback format=\"html\"><text></text></feedback></answer>\n";
                }
                break;

            case 'numerical':
                $answer = rtrim(rtrim(sprintf('%.10F', $question['answer']), '0'), '.');
                $tolerance = rtrim(rtrim(sprintf('%.10F', $question['tolerance']), '0'), '.');
                $xml .= "    <answer fraction=\"100\" format=\"moodle_auto_format\"><text>$answer</text>"
                    . "<feedback format=\"html\"><text></text></feedback><tolerance>$tolerance</tolerance></answer>\n";
                $xml .= "    <unitgradingtype>0</unitgradingtype>\n    <unitpenalty>0</unitpenalty>\n";
                $xml .= "    <showunits>3</showunits>\n    <unitsleft>0</unitsleft>\n";
                break;

            case 'stack':
                $xml .= '    <questionvariables><text>' . $x($question['variables']) . "</text></questionvariables>\n";
                $xml .= "    <specificfeedback format=\"html\"><text>[[feedback:prt1]]</text></specificfeedback>\n";
                $xml .= "    <input><name>ans1</name><type>algebraic</type><tans>ta1</tans><boxsize>20</boxsize>"
                    . "<mustverify>1</mustverify><showvalidation>1</showvalidation></input>\n";
                $xml .= "    <prt><name>prt1</name><value>1</value><autosimplify>1</autosimplify><feedbackstyle>1</feedbackstyle>"
                    . "<feedbackvariables><text></text></feedbackvariables>\n";
                $xml .= "      <node><name>0</name><answertest>AlgEquiv</answertest><sans>ans1</sans><tans>ta1</tans>"
                    . "<testoptions></testoptions><quiet>0</quiet>"
                    . "<truescoremode>=</truescoremode><truescore>1</truescore><truepenalty></truepenalty>"
                    . "<truenextnode>-1</truenextnode><trueanswernote>prt1-1-T</trueanswernote>"
                    . "<truefeedback format=\"html\"><text></text></truefeedback>"
                    . "<falsescoremode>=</falsescoremode><falsescore>0</falsescore><falsepenalty></falsepenalty>"
                    . "<falsenextnode>-1</falsenextnode><falseanswernote>prt1-1-F</falseanswernote>"
                    . "<falsefeedback format=\"html\"><text></text></falsefeedback></node>\n";
                $xml .= "    </prt>\n";
                break;

            case 'match':
            case 'ddmatch':
                $xml .= "    <shuffleanswers>true</shuffleanswers>\n";
                // Answers of match are plain text, those of ddmatch are HTML.
                $answer = $question['type'] === 'ddmatch'
                    ? fn(string $text): string => s($text)
                    : fn(string $text): string => $text;
                foreach ($question['pairs'] as $pair) {
                    $xml .= "    <subquestion format=\"html\"><text>" . $x('<p>' . s($pair['left']) . '</p>') . '</text>'
                        . '<answer format="html"><text>' . $x($answer($pair['right'])) . "</text></answer></subquestion>\n";
                }
                foreach ($question['distractors'] as $distractor) {
                    $xml .= '    <subquestion format="html"><text></text><answer format="html"><text>'
                        . $x($answer($distractor)) . "</text></answer></subquestion>\n";
                }
                break;

            case 'ordering':
                $xml .= "    <layouttype>VERTICAL</layouttype>\n    <selecttype>ALL</selecttype>\n";
                $xml .= "    <selectcount>0</selectcount>\n    <gradingtype>RELATIVE_NEXT_EXCLUDE_LAST</gradingtype>\n";
                $xml .= "    <showgrading>SHOW</showgrading>\n    <numberingstyle>none</numberingstyle>\n";
                // Without this element ordering fills in two default hints, which breaks the import of one hint.
                $xml .= "    <shownumcorrect>1</shownumcorrect>\n";
                foreach ($question['items'] as $item) {
                    $xml .= '    <answer fraction="1" format="html"><text>' . $x(s($item)) . '</text>'
                        . "<feedback format=\"html\"><text></text></feedback></answer>\n";
                }
                break;

            case 'gapfill':
                $xml .= "    <answerdisplay>gapfill</answerdisplay>\n    <delimitchars>[]</delimitchars>\n";
                $xml .= "    <casesensitive>0</casesensitive>\n    <noduplicates>0</noduplicates>\n";
                // Gaps are literal words; regular expressions stay off.
                $xml .= "    <disableregex>1</disableregex>\n    <fixedgapsize>0</fixedgapsize>\n";
                $xml .= "    <optionsaftertext>0</optionsaftertext>\n    <letterhints>0</letterhints>\n";
                $xml .= "    <singleuse>0</singleuse>\n";
                foreach ($question['answers'] as $answer) {
                    $xml .= '    <answer fraction="100" format="moodle_auto_format"><text>' . $x($answer) . '</text>'
                        . "<feedback format=\"moodle_auto_format\"><text></text></feedback></answer>\n";
                }
                break;

            case 'gapselect':
            case 'ddwtos':
                $xml .= "    <shuffleanswers>true</shuffleanswers>\n";
                $tag = $question['type'] === 'gapselect' ? 'selectoption' : 'dragbox';
                // The gaps of the question text point to these choices.
                $uses = array_count_values($question['answers']);
                foreach (self::choices($question) as $choice) {
                    // A word that fills several gaps must be draggable more than once.
                    $infinite = $tag === 'dragbox' && ($uses[$choice] ?? 0) > 1 ? '<infinite/>' : '';
                    $xml .= "    <$tag><text>" . $x($choice) . "</text><group>1</group>$infinite</$tag>\n";
                }
                break;
        }
        return $xml;
    }

    /**
     * Whether the XML of the type gets combined feedback and a hint.
     *
     * @param string $type Question type.
     * @return bool
     */
    public static function uses_feedback_and_hints(string $type): bool {
        return !in_array($type, self::SIMPLE_TYPES, true);
    }
}
