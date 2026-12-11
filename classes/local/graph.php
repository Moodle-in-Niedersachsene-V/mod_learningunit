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
 * Interactive graphs drawn with JSXGraph: a function with sliders, a line through two points or points.
 *
 * The block stores its settings as JSON. Terms are read by a small parser of our own (numbers, x,
 * parameters, + - * / ^, brackets and a few functions); they are never run as code. scorm/graph.js
 * has the same parser for the browser.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph {
    /** @var string Function with sliders for its parameters. */
    public const TEMPLATE_FUNCTION = 'function';

    /** @var string Line through two points with a slope triangle. */
    public const TEMPLATE_LINE = 'line';

    /** @var string Points in a coordinate system. */
    public const TEMPLATE_POINTS = 'points';

    /** @var string[] All templates. */
    public const TEMPLATES = [self::TEMPLATE_FUNCTION, self::TEMPLATE_LINE, self::TEMPLATE_POINTS];

    /** @var string[] Functions a term may use. */
    public const FUNCTIONS = ['sqrt', 'sin', 'cos', 'tan', 'abs', 'exp', 'ln', 'log'];

    /** @var int Most sliders. */
    public const MAX_SLIDERS = 6;

    /** @var int Most points. */
    public const MAX_POINTS = 10;

    /** @var int Longest term. */
    public const MAX_TERM = 200;

    /** @var string Path of JSXGraph in the plugin. */
    public const LIBRARY = '/mod/learningunit/thirdparty/jsxgraph/jsxgraphcore.js';

    /**
     * Settings of a new graph.
     *
     * @return array
     */
    public static function defaults(): array {
        return [
            'template' => self::TEMPLATE_FUNCTION,
            'caption' => '',
            'term' => 'a*(x-d)^2+e',
            'compare' => '',
            'sliders' => [
                ['name' => 'a', 'min' => -3, 'max' => 3, 'step' => 0.1, 'value' => 1],
                ['name' => 'd', 'min' => -5, 'max' => 5, 'step' => 0.5, 'value' => 0],
                ['name' => 'e', 'min' => -5, 'max' => 5, 'step' => 0.5, 'value' => 0],
            ],
            'points' => [['name' => 'A', 'x' => -2, 'y' => -1], ['name' => 'B', 'x' => 2, 'y' => 1]],
            'draggable' => true,
            'xmin' => -6,
            'xmax' => 6,
            'ymin' => -6,
            'ymax' => 6,
            'grid' => true,
            'task' => '',
            'targetpoints' => [],
            'targetterm' => '',
            'feedbackright' => '',
            'feedbackwrong' => '',
        ];
    }

    /**
     * Reads the stored settings; anything invalid falls back to the defaults.
     *
     * @param string $content JSON of the block.
     * @return array
     */
    public static function decode(string $content): array {
        $data = json_decode($content, true);
        $settings = self::defaults();
        if (!is_array($data)) {
            return $settings;
        }
        if (in_array($data['template'] ?? '', self::TEMPLATES, true)) {
            $settings['template'] = $data['template'];
        }
        $settings['caption'] = \core_text::substr(trim(clean_param((string) ($data['caption'] ?? ''), PARAM_TEXT)), 0, 255);
        foreach (['term', 'compare'] as $key) {
            $term = self::normalise_term((string) ($data[$key] ?? ''));
            $settings[$key] = $term;
        }
        $settings['sliders'] = [];
        foreach (array_slice(is_array($data['sliders'] ?? null) ? $data['sliders'] : [], 0, self::MAX_SLIDERS) as $slider) {
            $slider = self::clean_slider(is_array($slider) ? $slider : []);
            if ($slider) {
                $settings['sliders'][] = $slider;
            }
        }
        $settings['points'] = [];
        foreach (array_slice(is_array($data['points'] ?? null) ? $data['points'] : [], 0, self::MAX_POINTS) as $point) {
            $point = self::clean_point(is_array($point) ? $point : []);
            if ($point) {
                $settings['points'][] = $point;
            }
        }
        $settings['draggable'] = !empty($data['draggable']);
        $settings['grid'] = !empty($data['grid']);
        foreach (['task' => 500, 'feedbackright' => 255, 'feedbackwrong' => 255] as $key => $max) {
            $settings[$key] = \core_text::substr(trim(clean_param((string) ($data[$key] ?? ''), PARAM_TEXT)), 0, $max);
        }
        $settings['targetpoints'] = [];
        $targets = is_array($data['targetpoints'] ?? null) ? $data['targetpoints'] : [];
        foreach (array_slice($targets, 0, self::MAX_POINTS) as $point) {
            $point = self::clean_point(is_array($point) ? $point : []);
            if ($point) {
                $settings['targetpoints'][] = $point;
            }
        }
        $settings['targetterm'] = self::normalise_term((string) ($data['targetterm'] ?? ''));
        if (self::check_term($settings['targetterm'], []) !== null) {
            $settings['targetterm'] = '';
        }
        foreach (['xmin', 'xmax', 'ymin', 'ymax'] as $key) {
            if (isset($data[$key]) && is_numeric($data[$key])) {
                $settings[$key] = max(-1000, min(1000, (float) $data[$key]));
            }
        }
        if ($settings['xmin'] >= $settings['xmax'] || $settings['ymin'] >= $settings['ymax']) {
            foreach (['xmin', 'xmax', 'ymin', 'ymax'] as $key) {
                $settings[$key] = self::defaults()[$key];
            }
        }
        if (self::check_term($settings['term'], array_column($settings['sliders'], 'name')) !== null) {
            $settings['term'] = '';
        }
        if (self::check_term($settings['compare'], []) !== null) {
            $settings['compare'] = '';
        }
        return $settings;
    }

    /**
     * Content to store.
     *
     * @param array $settings Settings.
     * @return string JSON
     */
    public static function encode(array $settings): string {
        return (string) json_encode(self::decode((string) json_encode($settings)), JSON_UNESCAPED_UNICODE);
    }

    /**
     * A slider with a one letter name and a sensible range, or null.
     *
     * @param array $slider Raw slider.
     * @return array|null
     */
    private static function clean_slider(array $slider): ?array {
        $name = (string) ($slider['name'] ?? '');
        if (!preg_match('/^[a-wyz]$/', $name)) {
            return null;
        }
        $values = [];
        foreach (['min', 'max', 'step', 'value'] as $key) {
            if (!isset($slider[$key]) || !is_numeric($slider[$key])) {
                return null;
            }
            $values[$key] = max(-1000, min(1000, (float) $slider[$key]));
        }
        if ($values['min'] >= $values['max'] || $values['step'] <= 0) {
            return null;
        }
        $values['value'] = max($values['min'], min($values['max'], $values['value']));
        return ['name' => $name] + $values;
    }

    /**
     * A point with a short name, or null.
     *
     * @param array $point Raw point.
     * @return array|null
     */
    private static function clean_point(array $point): ?array {
        $name = trim(clean_param((string) ($point['name'] ?? ''), PARAM_TEXT));
        if (
            $name === '' || \core_text::strlen($name) > 3 || !isset($point['x'], $point['y'])
                || !is_numeric($point['x']) || !is_numeric($point['y'])
        ) {
            return null;
        }
        return [
            'name' => $name,
            'x' => max(-1000, min(1000, (float) $point['x'])),
            'y' => max(-1000, min(1000, (float) $point['y'])),
        ];
    }

    /**
     * Writes a term in the form the parser reads: · and × become *, − becomes -, ² and ³ become ^2 and ^3.
     *
     * @param string $term Term as typed.
     * @return string
     */
    public static function normalise_term(string $term): string {
        $term = strtr(trim($term), ['·' => '*', '×' => '*', '−' => '-', '–' => '-', '²' => '^2', '³' => '^3', ':' => '/']);
        $term = preg_replace('/^\s*(?:f\s*\(\s*x\s*\)|y)\s*=\s*/u', '', $term);
        return \core_text::substr(preg_replace('/\s+/u', '', $term), 0, self::MAX_TERM);
    }

    /**
     * Splits a term into tokens.
     *
     * @param string $term Normalised term.
     * @param string[] $parameters Names of the sliders.
     * @return array Tokens [type, value]; type is num, var, fn, op, ( or ).
     * @throws \moodle_exception If the term has a character the parser does not know.
     */
    private static function tokens(string $term, array $parameters): array {
        $tokens = [];
        $length = strlen($term);
        $i = 0;
        while ($i < $length) {
            $char = $term[$i];
            if (preg_match('/\G[0-9]+(?:[.,][0-9]+)?/', $term, $match, 0, $i)) {
                $tokens[] = ['num', (float) str_replace(',', '.', $match[0])];
                $i += strlen($match[0]);
                continue;
            }
            if (ctype_alpha($char)) {
                $rest = substr($term, $i);
                foreach (array_merge(self::FUNCTIONS, ['pi']) as $name) {
                    if (str_starts_with($rest, $name)) {
                        $tokens[] = $name === 'pi' ? ['num', M_PI] : ['fn', $name];
                        $i += strlen($name);
                        continue 2;
                    }
                }
                if ($char === 'x' || in_array($char, $parameters, true)) {
                    $tokens[] = ['var', $char];
                } else if ($char === 'e') {
                    $tokens[] = ['num', M_E];
                } else {
                    throw new \moodle_exception('graph:unknownname', 'mod_learningunit', '', $char);
                }
                $i++;
                continue;
            }
            if (strpos('+-*/^', $char) !== false) {
                $tokens[] = ['op', $char];
            } else if ($char === '(' || $char === ')') {
                $tokens[] = [$char, $char];
            } else {
                throw new \moodle_exception('graph:invalidchar', 'mod_learningunit', '', s($char));
            }
            $i++;
        }
        return $tokens;
    }

    /**
     * Parses a term into a tree.
     *
     * @param string $term Normalised term.
     * @param string[] $parameters Names of the sliders.
     * @return array Tree of nodes.
     * @throws \moodle_exception If the term is not valid.
     */
    public static function parse(string $term, array $parameters): array {
        $tokens = self::tokens($term, $parameters);
        $position = 0;
        $tree = self::parse_sum($tokens, $position);
        if ($position < count($tokens)) {
            throw new \moodle_exception('graph:invalidterm', 'mod_learningunit');
        }
        return $tree;
    }

    /**
     * Sum and difference.
     *
     * @param array $tokens Tokens.
     * @param int $position Current position.
     * @return array Node.
     */
    private static function parse_sum(array $tokens, int &$position): array {
        $node = self::parse_product($tokens, $position);
        while (isset($tokens[$position]) && $tokens[$position][0] === 'op' && in_array($tokens[$position][1], ['+', '-'], true)) {
            $op = $tokens[$position++][1];
            $node = ['op', $op, $node, self::parse_product($tokens, $position)];
        }
        return $node;
    }

    /**
     * Product and quotient, also without a sign: 2x, 3(x+1), a x.
     *
     * @param array $tokens Tokens.
     * @param int $position Current position.
     * @return array Node.
     */
    private static function parse_product(array $tokens, int &$position): array {
        $node = self::parse_unary($tokens, $position);
        while (isset($tokens[$position])) {
            $token = $tokens[$position];
            if ($token[0] === 'op' && in_array($token[1], ['*', '/'], true)) {
                $position++;
                $node = ['op', $token[1], $node, self::parse_unary($tokens, $position)];
            } else if (in_array($token[0], ['num', 'var', 'fn', '('], true)) {
                $node = ['op', '*', $node, self::parse_power($tokens, $position)];
            } else {
                break;
            }
        }
        return $node;
    }

    /**
     * Sign in front of a power: -x^2 is -(x^2).
     *
     * @param array $tokens Tokens.
     * @param int $position Current position.
     * @return array Node.
     */
    private static function parse_unary(array $tokens, int &$position): array {
        $token = $tokens[$position] ?? null;
        if ($token && $token[0] === 'op' && in_array($token[1], ['+', '-'], true)) {
            $position++;
            $operand = self::parse_unary($tokens, $position);
            return $token[1] === '-' ? ['neg', $operand] : $operand;
        }
        return self::parse_power($tokens, $position);
    }

    /**
     * Power, from right to left.
     *
     * @param array $tokens Tokens.
     * @param int $position Current position.
     * @return array Node.
     */
    private static function parse_power(array $tokens, int &$position): array {
        $base = self::parse_atom($tokens, $position);
        if (isset($tokens[$position]) && $tokens[$position] === ['op', '^']) {
            $position++;
            return ['op', '^', $base, self::parse_unary($tokens, $position)];
        }
        return $base;
    }

    /**
     * Number, variable, function call or bracket.
     *
     * @param array $tokens Tokens.
     * @param int $position Current position.
     * @return array Node.
     * @throws \moodle_exception If the term ends too early or has a stray sign.
     */
    private static function parse_atom(array $tokens, int &$position): array {
        $token = $tokens[$position++] ?? null;
        if ($token === null) {
            throw new \moodle_exception('graph:invalidterm', 'mod_learningunit');
        }
        if ($token[0] === 'num' || $token[0] === 'var') {
            return $token;
        }
        if ($token[0] === 'fn') {
            if (($tokens[$position][0] ?? '') !== '(') {
                throw new \moodle_exception('graph:invalidterm', 'mod_learningunit');
            }
            return ['fn', $token[1], self::parse_atom($tokens, $position)];
        }
        if ($token[0] === '(') {
            $node = self::parse_sum($tokens, $position);
            if (($tokens[$position++][0] ?? '') !== ')') {
                throw new \moodle_exception('graph:invalidterm', 'mod_learningunit');
            }
            return $node;
        }
        throw new \moodle_exception('graph:invalidterm', 'mod_learningunit');
    }

    /**
     * Value of a term tree.
     *
     * @param array $node Tree.
     * @param array $values Values of x and the parameters by name.
     * @return float NAN where the term is not defined.
     */
    public static function evaluate(array $node, array $values): float {
        switch ($node[0]) {
            case 'num':
                return (float) $node[1];
            case 'var':
                return (float) ($values[$node[1]] ?? NAN);
            case 'neg':
                return -self::evaluate($node[1], $values);
            case 'fn':
                $value = self::evaluate($node[2], $values);
                return match ($node[1]) {
                    'sqrt' => $value < 0 ? NAN : sqrt($value),
                    'sin' => sin($value),
                    'cos' => cos($value),
                    'tan' => tan($value),
                    'abs' => abs($value),
                    'exp' => exp($value),
                    'ln' => $value <= 0 ? NAN : log($value),
                    'log' => $value <= 0 ? NAN : log10($value),
                    default => NAN,
                };
        }
        $left = self::evaluate($node[2], $values);
        $right = self::evaluate($node[3], $values);
        return match ($node[1]) {
            '+' => $left + $right,
            '-' => $left - $right,
            '*' => $left * $right,
            '/' => $right == 0 ? NAN : $left / $right,
            '^' => self::power($left, $right),
            default => NAN,
        };
    }

    /**
     * Power that stays defined for negative bases with whole exponents.
     *
     * @param float $base Base.
     * @param float $exponent Exponent.
     * @return float
     */
    private static function power(float $base, float $exponent): float {
        if ($base < 0 && floor($exponent) != $exponent) {
            return NAN;
        }
        $value = $base ** $exponent;
        return is_finite($value) ? $value : NAN;
    }

    /**
     * Names of the variables a tree uses, without x.
     *
     * @param array $node Tree.
     * @return string[]
     */
    public static function used_parameters(array $node): array {
        if ($node[0] === 'var') {
            return $node[1] === 'x' ? [] : [$node[1]];
        }
        $names = [];
        foreach (array_slice($node, 1) as $child) {
            if (is_array($child)) {
                $names = array_merge($names, self::used_parameters($child));
            }
        }
        return array_values(array_unique($names));
    }

    /**
     * Checks a term; empty terms are allowed.
     *
     * @param string $term Normalised term.
     * @param string[] $parameters Names of the sliders.
     * @return string|null Error message or null.
     */
    public static function check_term(string $term, array $parameters): ?string {
        if ($term === '') {
            return null;
        }
        try {
            self::parse($term, $parameters);
        } catch (\moodle_exception $e) {
            return $e->getMessage();
        }
        return null;
    }

    /**
     * Reads the slider lines of the form: name ; from ; to ; step ; start.
     *
     * @param string $text Text of the form.
     * @return array{sliders: array, errors: string[]}
     */
    public static function parse_sliders(string $text): array {
        $sliders = [];
        $errors = [];
        foreach (preg_split('/\R/u', $text) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode(';', $line));
            $numbers = array_map(fn(string $part): string => str_replace(',', '.', $part), array_slice($parts, 1));
            $slider = self::clean_slider([
                'name' => $parts[0],
                'min' => $numbers[0] ?? null,
                'max' => $numbers[1] ?? null,
                'step' => $numbers[2] ?? null,
                'value' => $numbers[3] ?? ($numbers[0] ?? null),
            ]);
            if (!$slider) {
                $errors[] = get_string('graph:invalidslider', 'mod_learningunit', $index + 1);
                continue;
            }
            $sliders[] = $slider;
        }
        $names = array_column($sliders, 'name');
        if (count($names) !== count(array_unique($names))) {
            $errors[] = get_string('graph:duplicateslider', 'mod_learningunit');
        }
        if (count($sliders) > self::MAX_SLIDERS) {
            $errors[] = get_string('graph:toomanysliders', 'mod_learningunit', self::MAX_SLIDERS);
        }
        return ['sliders' => $sliders, 'errors' => $errors];
    }

    /**
     * Slider lines for the form.
     *
     * @param array $sliders Sliders.
     * @return string
     */
    public static function format_sliders(array $sliders): string {
        $lines = [];
        foreach ($sliders as $slider) {
            $lines[] = implode(' ; ', [$slider['name'], self::number($slider['min']), self::number($slider['max']),
                self::number($slider['step']), self::number($slider['value'])]);
        }
        return implode("\n", $lines);
    }

    /**
     * Reads the point lines of the form: name ; x ; y.
     *
     * @param string $text Text of the form.
     * @return array{points: array, errors: string[]}
     */
    public static function parse_points(string $text): array {
        $points = [];
        $errors = [];
        foreach (preg_split('/\R/u', $text) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map(fn(string $part): string => str_replace(',', '.', trim($part)), explode(';', $line));
            $point = self::clean_point(['name' => $parts[0], 'x' => $parts[1] ?? null, 'y' => $parts[2] ?? null]);
            if (!$point) {
                $errors[] = get_string('graph:invalidpoint', 'mod_learningunit', $index + 1);
                continue;
            }
            $points[] = $point;
        }
        if (count($points) > self::MAX_POINTS) {
            $errors[] = get_string('graph:toomanypoints', 'mod_learningunit', self::MAX_POINTS);
        }
        return ['points' => $points, 'errors' => $errors];
    }

    /**
     * Point lines for the form.
     *
     * @param array $points Points.
     * @return string
     */
    public static function format_points(array $points): string {
        $lines = [];
        foreach ($points as $point) {
            $lines[] = implode(' ; ', [$point['name'], self::number($point['x']), self::number($point['y'])]);
        }
        return implode("\n", $lines);
    }

    /**
     * Sliders for parameters of the term that have none yet: a, m and k start at 1, the others at 0.
     *
     * A single e counts as a parameter (vertex form a(x-d)^2+e); Euler's number is written exp(1).
     *
     * @param string $term Normalised term.
     * @param array $sliders Sliders of the teacher.
     * @return array Sliders.
     */
    public static function add_missing_sliders(string $term, array $sliders): array {
        $letters = array_diff(array_unique(preg_split(
            '//',
            preg_replace('/sqrt|sin|cos|tan|abs|exp|ln|log|pi/', '', $term),
            -1,
            PREG_SPLIT_NO_EMPTY
        )), ['x']);
        $known = array_column($sliders, 'name');
        foreach ($letters as $letter) {
            if (preg_match('/^[a-wyz]$/', $letter) && !in_array($letter, $known, true)) {
                $sliders[] = $letter === 'a' || $letter === 'm' || $letter === 'k'
                    ? ['name' => $letter, 'min' => -3, 'max' => 3, 'step' => 0.1, 'value' => 1]
                    : ['name' => $letter, 'min' => -5, 'max' => 5, 'step' => 0.5, 'value' => 0];
            }
        }
        return array_slice($sliders, 0, self::MAX_SLIDERS);
    }

    /**
     * A number as the teacher would type it: decimal sign of the language, no trailing zeros.
     *
     * @param float $value Number.
     * @return string
     */
    public static function number(float $value): string {
        $text = rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
        $text = $text === '-0' ? '0' : $text;
        return str_replace('.', get_string('decsep', 'langconfig'), $text);
    }

    /** @var float Tolerance when checking a task. */
    public const TOLERANCE = 1e-6;

    /** @var int Most slider combinations tried when looking for a solution. */
    public const MAX_TRIES = 100000;

    /**
     * Whether the graph has a task learners can check.
     *
     * @param array $settings Settings.
     * @return bool
     */
    public static function has_task(array $settings): bool {
        return match ($settings['template']) {
            self::TEMPLATE_FUNCTION, self::TEMPLATE_POINTS => !empty($settings['targetpoints']),
            self::TEMPLATE_LINE => ($settings['targetterm'] ?? '') !== '',
            default => false,
        };
    }

    /**
     * Whether the state of the settings solves the task.
     *
     * @param array $settings Settings with slider values and point positions.
     * @return bool
     */
    public static function is_solved(array $settings): bool {
        if ($settings['template'] === self::TEMPLATE_FUNCTION) {
            $values = array_column($settings['sliders'], 'value', 'name');
            $tree = self::parse($settings['term'], array_keys($values));
            foreach ($settings['targetpoints'] as $point) {
                if (abs(self::evaluate($tree, ['x' => $point['x']] + $values) - $point['y']) > self::TOLERANCE) {
                    return false;
                }
            }
            return (bool) $settings['targetpoints'];
        }
        if ($settings['template'] === self::TEMPLATE_LINE) {
            [$a, $b] = array_values($settings['points']) + [null, null];
            if (!$a || !$b || abs($a['x'] - $b['x']) < self::TOLERANCE) {
                return false;
            }
            $tree = self::parse($settings['targetterm'], []);
            return abs(self::evaluate($tree, ['x' => $a['x']]) - $a['y']) <= self::TOLERANCE
                && abs(self::evaluate($tree, ['x' => $b['x']]) - $b['y']) <= self::TOLERANCE;
        }
        $positions = [];
        foreach ($settings['points'] as $point) {
            $positions[$point['name']] = $point;
        }
        foreach ($settings['targetpoints'] as $target) {
            $point = $positions[$target['name']] ?? null;
            if (!$point || abs($point['x'] - $target['x']) > self::TOLERANCE || abs($point['y'] - $target['y']) > self::TOLERANCE) {
                return false;
            }
        }
        return (bool) $settings['targetpoints'];
    }

    /**
     * Whether there are too many slider states to look for a solution.
     *
     * @param array $settings Settings.
     * @return bool
     */
    public static function too_many_states(array $settings): bool {
        if ($settings['template'] !== self::TEMPLATE_FUNCTION) {
            return false;
        }
        $count = 1;
        foreach ($settings['sliders'] as $slider) {
            $count *= (int) floor(($slider['max'] - $slider['min']) / $slider['step'] + self::TOLERANCE) + 1;
        }
        return $count > self::MAX_TRIES;
    }

    /**
     * The settings in a solved state: slider values or point positions that solve the task.
     *
     * Learners move points in whole steps and sliders in their steps, so only those states are tried.
     *
     * @param array $settings Settings.
     * @return array|null Solved settings, or null if no solution was found (or there are too many states to try).
     */
    public static function solve(array $settings): ?array {
        if (!self::has_task($settings)) {
            return null;
        }
        if ($settings['template'] === self::TEMPLATE_POINTS) {
            $targets = array_column($settings['targetpoints'], null, 'name');
            foreach ($settings['points'] as $index => $point) {
                if (isset($targets[$point['name']])) {
                    $settings['points'][$index]['x'] = $targets[$point['name']]['x'];
                    $settings['points'][$index]['y'] = $targets[$point['name']]['y'];
                }
            }
            return self::is_solved($settings) ? $settings : null;
        }
        if ($settings['template'] === self::TEMPLATE_LINE) {
            $tree = self::parse($settings['targetterm'], []);
            $found = [];
            for ($x = (int) ceil($settings['xmin']); $x <= (int) floor($settings['xmax']) && count($found) < 2; $x++) {
                $y = self::evaluate($tree, ['x' => $x]);
                if (is_finite($y) && abs($y - round($y)) <= self::TOLERANCE && $y >= $settings['ymin'] && $y <= $settings['ymax']) {
                    $found[] = ['x' => (float) $x, 'y' => (float) round($y)];
                }
            }
            if (count($found) < 2 || count($settings['points']) < 2) {
                return null;
            }
            foreach ([0, 1] as $index) {
                $settings['points'][$index] = ['name' => $settings['points'][$index]['name']] + $found[$index];
            }
            return self::is_solved($settings) ? $settings : null;
        }
        $choices = [];
        $count = 1;
        foreach ($settings['sliders'] as $slider) {
            $steps = (int) floor(($slider['max'] - $slider['min']) / $slider['step'] + self::TOLERANCE);
            $choices[] = $steps + 1;
            $count *= $steps + 1;
            if ($count > self::MAX_TRIES) {
                return null;
            }
        }
        for ($index = 0; $index < $count; $index++) {
            $rest = $index;
            foreach ($settings['sliders'] as $key => $slider) {
                $settings['sliders'][$key]['value'] = $slider['min'] + ($rest % $choices[$key]) * $slider['step'];
                $rest = intdiv($rest, $choices[$key]);
            }
            if (self::is_solved($settings)) {
                return $settings;
            }
        }
        return null;
    }

    /**
     * Short description for the editor overview.
     *
     * @param string $content Stored content.
     * @return string Plain text.
     */
    public static function preview(string $content): string {
        $settings = self::decode($content);
        $name = get_string('graph:template_' . $settings['template'], 'mod_learningunit');
        if ($settings['template'] === self::TEMPLATE_FUNCTION) {
            $sliders = array_column($settings['sliders'], 'name');
            return $name . ': f(x) = ' . $settings['term'] . ($sliders ? ' (' . implode(', ', $sliders) . ')' : '');
        }
        return $name . ': ' . implode(', ', array_column($settings['points'], 'name'));
    }

    /**
     * HTML of a graph; scorm/graph.js draws it with JSXGraph.
     *
     * @param string $content Stored content.
     * @param string $library Address of jsxgraphcore.js.
     * @param bool $static Whether to draw the start state without sliders (print view).
     * @param bool $solution Whether to draw the solved state (print view with solution).
     * @return string HTML
     */
    public static function render(string $content, string $library, bool $static = false, bool $solution = false): string {
        $settings = self::decode($content);
        if ($settings['template'] === self::TEMPLATE_FUNCTION && $settings['term'] === '') {
            return '';
        }
        if ($solution) {
            $settings = self::solve($settings) ?? $settings;
        }
        $settings['hastask'] = self::has_task($settings);
        if ($settings['template'] !== self::TEMPLATE_FUNCTION && !$static && $settings['hastask']) {
            $settings['draggable'] = true;
        }
        $strings = [];
        foreach (['slope', 'equation', 'vertical', 'coordinates', 'boardlabel', 'check', 'right', 'wrong'] as $key) {
            $strings[$key] = get_string('graph:js_' . $key, 'mod_learningunit');
        }
        $caption = $settings['caption'] !== '' ? \html_writer::tag('figcaption', s($settings['caption'])) : '';
        if ($settings['task'] !== '') {
            $caption = \html_writer::div(s($settings['task']), 'lu-graph-task') . $caption;
        }
        $fallback = \html_writer::tag('noscript', s(self::preview($content)));
        return \html_writer::tag('figure', $caption . $fallback, [
            'class' => 'lu-graph' . ($static ? ' lu-graph-static' : ''),
            'data-graph' => json_encode($settings, JSON_UNESCAPED_UNICODE),
            'data-strings' => json_encode($strings, JSON_UNESCAPED_UNICODE),
            'data-library' => $library,
            'data-decsep' => get_string('decsep', 'langconfig'),
            'data-static' => $static ? '1' : '0',
        ]);
    }
}
