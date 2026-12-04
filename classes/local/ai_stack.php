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
 * STACK questions written by the AI: format, check, preview and Moodle XML.
 *
 * The AI describes a STACK question as JSON: question variables, inputs,
 * potential response trees (PRTs) with nodes and question tests. Everything is
 * checked here before the XML is written: names, answer tests, scores, the
 * structure of the trees (no loops, every node reachable), the use of every
 * input and a list of forbidden Maxima commands. STACK checks the question
 * again on import with its own rules and marks it as broken if Maxima fails.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class ai_stack {
    /** @var string Maxima commands that are refused (STACK checks again on import). */
    private const FORBIDDEN = '~(\?|:lisp|\b(system|load|batch\w*|writefile|open[arw]\w*|with_stdout|save|stringout|'
        . 'compile\w*|translate\w*|kill|remvalue|declare|run_testsuite|setup_\w+|eval_string|parse_string)\b)~i';

    /** @var string[] Answer tests that the AI may use. */
    private const ANSWERTESTS = [
        'AlgEquiv', 'AlgEquivNouns', 'EqualComAss', 'CasEqual', 'SameType', 'SubstEquiv', 'SysEquiv', 'Sets',
        'Expanded', 'FacForm', 'SingleFrac', 'PartFrac', 'CompSquare', 'GT', 'GTE', 'NumAbsolute', 'NumRelative',
        'NumSigFigs', 'NumDecPlaces', 'UnitsAbsolute', 'UnitsRelative', 'LowestTerms', 'Diff', 'Int', 'Antidiff',
    ];

    /** @var string[] Input types that the AI may use. */
    private const INPUTTYPES = ['algebraic', 'numerical', 'units'];

    /** @var string Pattern of a name of a variable, input or PRT. */
    private const NAME = '~^[a-zA-Z][a-zA-Z0-9_]{0,31}$~';

    /** @var int Maximum length of a Maxima field. */
    private const MAX_MAXIMA = 3000;

    /**
     * Description of the JSON format for the prompt.
     *
     * @return string
     */
    public static function prompt_format(): string {
        return '{"type": "stack", "name": "short title", '
            . '"text": "question text; paragraphs separated by blank lines; values as {@a@}, formulas as \\\\(LaTeX\\\\); '
            . 'place every input as [[input:ans1]] [[validation:ans1]]", '
            . '"variables": "Maxima question variables, e.g. a:rand(5)+2; ta:expand((x+a)^2);", '
            . '"note": "question note that distinguishes random variants, e.g. {@[a]@} (needed if rand is used)", '
            . '"inputs": [{"name": "ans1", "type": "algebraic|numerical|units", "answer": "ta", "boxsize": 15}], '
            . '"prts": [{"name": "prt1", "value": 1, "feedbackvariables": "", "nodes": [{"test": "AlgEquiv", '
            . '"sans": "ans1", "tans": "ta", "options": "", "quiet": false, '
            . '"true": {"score": 1, "next": -1, "feedback": ""}, '
            . '"false": {"score": 0, "next": 1, "feedback": "hint for a typical mistake"}}]}], '
            . '"tests": [{"inputs": {"ans1": "ta"}, "expected": {"prt1": {"score": 1, "note": "0-T"}}}], '
            . '"hint": "hint", "feedback": "worked solution"}'
            . ' – STACK: 1 to 4 inputs, 1 to 3 PRTs with 1 to 10 nodes each. Nodes are numbered from 0 in the list; '
            . '"next" is -1 (end) or a later node number. Use further nodes for typical mistakes with helpful feedback. '
            . 'Answer tests: ' . implode(', ', self::ANSWERTESTS) . '; numerical tests need a tolerance in "options". '
            . 'Give 2 to 6 tests with the expected score and answer note ("node-T" or "node-F") of every PRT. '
            . 'Use only standard Maxima functions, no [[if]] or other blocks in the text';
    }

    /**
     * Check a STACK question; null if it cannot be used.
     *
     * @param array $item The question from the answer of the AI.
     * @param array $question The checked common fields.
     * @return array|null
     */
    public static function normalise(array $item, array $question): ?array {
        $variables = self::maxima($item['variables'] ?? '');
        $note = ai_question_types::plain($item['note'] ?? '', 500);
        if ($variables === null || str_contains($note, '[[')) {
            return null;
        }
        if ($note === '' && stripos($variables, 'rand') !== false) {
            // STACK needs a question note when variants are random: list the values of all variables.
            preg_match_all('~(?:^|;)\s*([a-zA-Z][a-zA-Z0-9_]*)\s*:~', $variables, $matches);
            $note = '{@[' . implode(', ', array_unique($matches[1])) . ']@}';
        }

        // Inputs.
        $inputs = [];
        foreach (array_slice((array) ($item['inputs'] ?? []), 0, 5) as $input) {
            $name = (string) ($input['name'] ?? '');
            $type = (string) ($input['type'] ?? 'algebraic');
            $answer = self::maxima($input['answer'] ?? '', false);
            if (
                !preg_match(self::NAME, $name) || isset($inputs[$name]) || !in_array($type, self::INPUTTYPES, true)
                    || $answer === null || $answer === ''
            ) {
                return null;
            }
            $inputs[$name] = ['name' => $name, 'type' => $type, 'answer' => $answer,
                'boxsize' => max(3, min(40, (int) ($input['boxsize'] ?? 15)))];
        }
        if (!$inputs || count($inputs) > 4) {
            return null;
        }

        // Text: only [[input:…]] and [[validation:…]] of declared inputs; validation is added if missing.
        $text = trim(preg_replace("~[ \t]+~", ' ', strip_tags((string) ($item['text'] ?? ''))));
        preg_match_all('~\[\[([^\]]*)\]\]~', $text, $blocks);
        foreach ($blocks[1] as $block) {
            if (!preg_match('~^(input|validation):([a-zA-Z][a-zA-Z0-9_]*)$~', $block, $parts) || !isset($inputs[$parts[2]])) {
                return null;
            }
        }
        foreach ($inputs as $name => $input) {
            if (!str_contains($text, "[[input:$name]]")) {
                return null;
            }
            if (!str_contains($text, "[[validation:$name]]")) {
                $text = str_replace("[[input:$name]]", "[[input:$name]] [[validation:$name]]", $text);
            }
        }
        if (\core_text::strlen($text) > 4000) {
            return null;
        }

        // PRTs.
        $prts = [];
        $used = '';
        foreach (array_slice((array) ($item['prts'] ?? []), 0, 4) as $prt) {
            $name = (string) ($prt['name'] ?? '');
            $feedbackvariables = self::maxima($prt['feedbackvariables'] ?? '');
            $nodes = self::nodes((array) ($prt['nodes'] ?? []));
            if (
                !preg_match(self::NAME, $name) || isset($prts[$name]) || isset($inputs[$name])
                    || $feedbackvariables === null || $nodes === null
            ) {
                return null;
            }
            $value = (float) ($prt['value'] ?? 1);
            $prts[$name] = ['name' => $name, 'value' => $value > 0 && $value <= 10 ? $value : 1,
                'feedbackvariables' => $feedbackvariables, 'nodes' => $nodes];
            $used .= ' ' . $feedbackvariables . ' ' . implode(' ', array_column($nodes, 'sans'))
                . ' ' . implode(' ', array_column($nodes, 'tans'));
        }
        if (!$prts || count($prts) > 3) {
            return null;
        }
        // Every input must be used in a tree.
        foreach (array_keys($inputs) as $name) {
            if (!preg_match('~\b' . preg_quote($name, '~') . '\b~', $used)) {
                return null;
            }
        }

        // Maxima inside the texts.
        $castext = $text . ' ' . $note . ' ' . ($question['feedback'] ?? '');
        foreach ($prts as $prt) {
            foreach ($prt['nodes'] as $node) {
                $castext .= ' ' . $node['true']['feedback'] . ' ' . $node['false']['feedback'];
            }
        }
        preg_match_all('~\{[@#](.*?)[@#]\}~s', $castext, $castparts);
        if (preg_match(self::FORBIDDEN, implode(' ', $castparts[1]))) {
            return null;
        }

        $question['text'] = $text;
        $question['variables'] = $variables;
        $question['note'] = $note;
        $question['inputs'] = array_values($inputs);
        $question['prts'] = array_values($prts);
        $question['tests'] = self::tests((array) ($item['tests'] ?? []), $inputs, $prts);
        return $question;
    }

    /**
     * Check Maxima code; null if it is not allowed.
     *
     * @param mixed $value The code.
     * @param bool $multiline Whether line breaks are allowed.
     * @return string|null
     */
    private static function maxima($value, bool $multiline = true): ?string {
        if (!is_scalar($value) || is_bool($value)) {
            return null;
        }
        $code = trim((string) $value);
        if (!$multiline) {
            $code = preg_replace('~\s+~', ' ', $code);
        }
        // No markup: closing tags, comments or CDATA ends do not belong into Maxima.
        if (
            \core_text::strlen($code) > self::MAX_MAXIMA || preg_match(self::FORBIDDEN, $code)
                || preg_match('~</|<!|\]\]>~', $code)
        ) {
            return null;
        }
        return $code;
    }

    /**
     * Check the nodes of a tree: answer tests, scores and a structure without loops in which every node is reachable.
     *
     * @param array $items Nodes from the answer of the AI.
     * @return array|null
     */
    private static function nodes(array $items): ?array {
        $count = count($items);
        if ($count < 1 || $count > 10) {
            return null;
        }
        $nodes = [];
        foreach (array_values($items) as $index => $item) {
            $test = (string) ($item['test'] ?? 'AlgEquiv');
            $sans = self::maxima($item['sans'] ?? '', false);
            $tans = self::maxima($item['tans'] ?? '', false);
            $options = self::maxima($item['options'] ?? '', false);
            if (
                !is_array($item) || !in_array($test, self::ANSWERTESTS, true) || !$sans || $tans === null || $tans === ''
                    || $options === null
            ) {
                return null;
            }
            $node = ['test' => $test, 'sans' => $sans, 'tans' => $tans, 'options' => $options,
                'quiet' => !empty($item['quiet'])];
            foreach (['true', 'false'] as $branch) {
                $data = is_array($item[$branch] ?? null) ? $item[$branch] : [];
                $next = (int) ($data['next'] ?? -1);
                $score = (float) ($data['score'] ?? ($branch === 'true' ? 1 : 0));
                // Only later nodes may follow: this rules out loops.
                if ($next !== -1 && ($next <= $index || $next >= $count) || $score < 0 || $score > 1) {
                    return null;
                }
                $node[$branch] = ['next' => $next, 'score' => $score,
                    'feedback' => ai_question_types::plain($data['feedback'] ?? '', 1000)];
            }
            $nodes[] = $node;
        }
        // Every node must be reachable from node 0.
        $reached = [0 => true];
        foreach ($nodes as $index => $node) {
            if (!isset($reached[$index])) {
                return null;
            }
            foreach (['true', 'false'] as $branch) {
                if ($node[$branch]['next'] >= 0) {
                    $reached[$node[$branch]['next']] = true;
                }
            }
        }
        return $nodes;
    }

    /**
     * Check the question tests; invalid tests are left out.
     *
     * @param array $items Tests from the answer of the AI.
     * @param array $inputs Checked inputs by name.
     * @param array $prts Checked PRTs by name.
     * @return array
     */
    private static function tests(array $items, array $inputs, array $prts): array {
        $tests = [];
        foreach (array_slice($items, 0, 8) as $item) {
            $values = [];
            foreach ((array) ($item['inputs'] ?? []) as $name => $value) {
                $value = self::maxima($value, false);
                if (!isset($inputs[$name]) || $value === null) {
                    continue 2;
                }
                $values[$name] = $value;
            }
            $expected = [];
            foreach ((array) ($item['expected'] ?? []) as $name => $result) {
                $note = (string) ($result['note'] ?? '');
                $score = (float) ($result['score'] ?? 0);
                if (
                    !isset($prts[$name]) || !preg_match('~^(\d+)-([TF])$~', $note, $parts)
                        || (int) $parts[1] >= count($prts[$name]['nodes']) || $score < 0 || $score > 1
                ) {
                    continue 2;
                }
                $expected[$name] = ['score' => $score, 'note' => $name . '-' . $note];
            }
            if ($values && $expected) {
                $tests[] = ['inputs' => $values, 'expected' => $expected];
            }
        }
        return $tests;
    }

    /**
     * Escaped HTML list items for the review.
     *
     * @param array $question A checked STACK question.
     * @return string[]
     */
    public static function preview_items(array $question): array {
        $items = [get_string('ai:stackvariables', 'mod_learningunit') . \html_writer::tag('pre', s($question['variables']))];
        foreach ($question['inputs'] as $input) {
            $items[] = get_string('ai:stackinput', 'mod_learningunit', (object) [
                'name' => s($input['name']), 'type' => s($input['type']), 'answer' => s($input['answer'])]);
        }
        foreach ($question['prts'] as $prt) {
            $nodes = [];
            foreach ($prt['nodes'] as $index => $node) {
                $branches = [];
                foreach (['true' => 'T', 'false' => 'F'] as $branch => $label) {
                    $next = $node[$branch]['next'] === -1 ? '■' : '→ ' . $node[$branch]['next'];
                    $feedback = $node[$branch]['feedback'];
                    $feedback = $feedback !== '' ? ' – ' . \html_writer::tag('em', s($feedback)) : '';
                    $branches[] = $label . ': ' . format_float($node[$branch]['score'], -1) . ' ' . $next . $feedback;
                }
                $nodes[] = $index . ': ' . s($node['test']) . '(' . s($node['sans']) . ', ' . s($node['tans'])
                    . ($node['options'] !== '' ? ', ' . s($node['options']) : '') . ')' . \html_writer::alist($branches);
            }
            $items[] = s($prt['name']) . ' (' . format_float($prt['value'], -1) . ')' . \html_writer::alist($nodes);
        }
        $items[] = get_string('ai:stacktests', 'mod_learningunit', count($question['tests']));
        $items[] = get_string('ai:stackcheck', 'mod_learningunit');
        return $items;
    }

    /**
     * Question text as HTML: one paragraph per block of text.
     *
     * @param array $question A checked STACK question.
     * @return string
     */
    public static function question_html(array $question): string {
        $html = '';
        foreach (preg_split('~\n\s*\n~', $question['text']) as $paragraph) {
            if (trim($paragraph) !== '') {
                $html .= '<p>' . nl2br(s(trim($paragraph)), false) . '</p>';
            }
        }
        return $html;
    }

    /**
     * The STACK specific part of the Moodle XML.
     *
     * @param array $question A checked STACK question.
     * @return string
     */
    public static function xml_body(array $question): string {
        $x = [ai_question_types::class, 'x'];
        $html = fn(string $plain): string => $plain === '' ? '' : '<p>' . s($plain) . '</p>';
        $feedbacks = array_map(fn(array $prt): string => '[[feedback:' . $prt['name'] . ']]', $question['prts']);

        $xml = '    <questionvariables><text>' . $x($question['variables']) . "</text></questionvariables>\n";
        $xml .= '    <specificfeedback format="html"><text>' . $x(implode("\n", $feedbacks)) . "</text></specificfeedback>\n";
        $xml .= '    <questionnote format="html"><text>' . $x($question['note']) . "</text></questionnote>\n";
        $xml .= "    <questionsimplify>1</questionsimplify>\n    <assumepositive>0</assumepositive>\n"
            . "    <assumereal>0</assumereal>\n";
        foreach ($question['inputs'] as $input) {
            $xml .= '    <input><name>' . $input['name'] . '</name><type>' . $input['type'] . '</type><tans>'
                . $x($input['answer']) . '</tans><boxsize>' . $input['boxsize'] . '</boxsize><strictsyntax>1</strictsyntax>'
                . '<insertstars>0</insertstars><forbidfloat>0</forbidfloat><requirelowestterms>0</requirelowestterms>'
                . '<checkanswertype>0</checkanswertype><mustverify>1</mustverify><showvalidation>1</showvalidation>'
                . "<options></options></input>\n";
        }
        foreach ($question['prts'] as $prt) {
            $xml .= '    <prt><name>' . $prt['name'] . '</name><value>' . $prt['value'] . '</value>'
                . '<autosimplify>1</autosimplify><feedbackstyle>1</feedbackstyle><feedbackvariables><text>'
                . $x($prt['feedbackvariables']) . "</text></feedbackvariables>\n";
            foreach ($prt['nodes'] as $index => $node) {
                $xml .= '      <node><name>' . $index . '</name><answertest>' . $node['test'] . '</answertest>'
                    . '<sans>' . $x($node['sans']) . '</sans><tans>' . $x($node['tans']) . '</tans>'
                    . '<testoptions>' . $x($node['options']) . '</testoptions><quiet>' . ($node['quiet'] ? 1 : 0) . '</quiet>';
                foreach (['true' => 'T', 'false' => 'F'] as $branch => $letter) {
                    $data = $node[$branch];
                    $xml .= "<{$branch}scoremode>=</{$branch}scoremode><{$branch}score>{$data['score']}</{$branch}score>"
                        . "<{$branch}penalty></{$branch}penalty><{$branch}nextnode>{$data['next']}</{$branch}nextnode>"
                        . "<{$branch}answernote>{$prt['name']}-$index-$letter</{$branch}answernote>"
                        . "<{$branch}feedback format=\"html\"><text>" . $x($html($data['feedback']))
                        . "</text></{$branch}feedback>";
                }
                $xml .= "</node>\n";
            }
            $xml .= "    </prt>\n";
        }
        foreach ($question['tests'] as $number => $test) {
            $xml .= '    <qtest><testcase>' . ($number + 1) . '</testcase><description>AI</description>';
            foreach ($test['inputs'] as $name => $value) {
                $xml .= "<testinput><name>$name</name><value>" . $x($value) . '</value></testinput>';
            }
            foreach ($test['expected'] as $name => $result) {
                $xml .= "<expected><name>$name</name><expectedscore>{$result['score']}</expectedscore>"
                    . '<expectedpenalty>0</expectedpenalty><expectedanswernote>' . $x($result['note'])
                    . '</expectedanswernote></expected>';
            }
            $xml .= "</qtest>\n";
        }
        return $xml;
    }
}
