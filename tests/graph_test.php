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

namespace mod_learningunit;

use mod_learningunit\form\graph_block_form;
use mod_learningunit\local\ai_assistant;
use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\graph;
use mod_learningunit\local\scorm_export;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for interactive graphs.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(graph::class)]
#[CoversClass(graph_block_form::class)]
final class graph_test extends \advanced_testcase {
    /**
     * Terms and their values.
     *
     * @return array
     */
    public static function term_provider(): array {
        return [
            'vertex form' => ['a*(x-d)^2+e', ['a', 'd', 'e'], ['x' => 3, 'a' => 2, 'd' => 1, 'e' => -1], 7.0],
            'implicit' => ['2x^2-3x+1', [], ['x' => 2], 3.0],
            'sign before power' => ['-x^2', [], ['x' => 3], -9.0],
            'function and bracket' => ['sqrt(x)+2(x+1)', [], ['x' => 4], 12.0],
            'typed signs' => ['f(x)=0,5·x²', [], ['x' => 2], 2.0],
            'pi' => ['sin(pi/2)', [], ['x' => 0], 1.0],
            'negative exponent' => ['2^-1', [], ['x' => 0], 0.5],
            'two brackets' => ['(x-1)(x+2)', [], ['x' => 2], 4.0],
            'line' => ['mx+n', ['m', 'n'], ['x' => 2, 'm' => 3, 'n' => 1], 7.0],
        ];
    }

    /**
     * Terms are parsed and calculated without running code.
     *
     * @param string $term Term as typed.
     * @param array $parameters Slider names.
     * @param array $values Values.
     * @param float $expected Expected value.
     */
    #[DataProvider('term_provider')]
    public function test_terms(string $term, array $parameters, array $values, float $expected): void {
        $tree = graph::parse(graph::normalise_term($term), $parameters);
        $this->assertEqualsWithDelta($expected, graph::evaluate($tree, $values), 1e-9);
    }

    /**
     * Invalid terms are reported; undefined values are NAN.
     */
    public function test_invalid_terms(): void {
        foreach (['2*', 'x+)', 'sin x', '3$x', 'system(1)'] as $term) {
            $this->assertNotNull(graph::check_term(graph::normalise_term($term), []), $term);
        }
        $this->assertNotNull(graph::check_term('a*x', []));
        $this->assertNull(graph::check_term('a*x', ['a']));
        $this->assertNan(graph::evaluate(graph::parse('sqrt(x)', []), ['x' => -1]));
        $this->assertNan(graph::evaluate(graph::parse('1/x', []), ['x' => 0]));
        $this->assertSame(['a', 'd'], graph::used_parameters(graph::parse('a(x-d)^2', ['a', 'd', 'e'])));
    }

    /**
     * Slider and point lines of the form.
     */
    public function test_sliders_and_points(): void {
        $this->resetAfterTest();
        $parsed = graph::parse_sliders("a ; -3 ; 3 ; 0,1 ; 1\nq;1;0;1;1\nx;0;1;1;0");
        $this->assertSame(['a'], array_column($parsed['sliders'], 'name'));
        $this->assertCount(2, $parsed['errors']);
        $this->assertSame($parsed['sliders'], graph::parse_sliders(graph::format_sliders($parsed['sliders']))['sliders']);
        $this->assertSame(['a', 'd', 'e'], array_column(graph::add_missing_sliders('a(x-d)^2+e', []), 'name'));

        $points = graph::parse_points("A ; 1 ; 2\nB;-1,5;0\nzu lang;1;1");
        $this->assertSame([['name' => 'A', 'x' => 1.0, 'y' => 2.0], ['name' => 'B', 'x' => -1.5, 'y' => 0.0]], $points['points']);
        $this->assertCount(1, $points['errors']);
    }

    /**
     * The form adds missing sliders, reports unused ones and checks the range.
     */
    public function test_form_settings(): void {
        $this->resetAfterTest();
        $data = ['template' => 'function', 'term' => 'a*(x-d)^2', 'sliders' => '', 'compare' => 'x^2',
            'xmin' => '-5', 'xmax' => '5', 'ymin' => '-2,5', 'ymax' => '7', 'grid' => 1];
        [$settings, $errors] = graph_block_form::to_settings($data);
        $this->assertSame([], $errors);
        $this->assertSame(['a', 'd'], array_column($settings['sliders'], 'name'));
        $this->assertSame(-2.5, $settings['ymin']);

        [, $errors] = graph_block_form::to_settings(['sliders' => "q;0;1;1;0"] + $data);
        $this->assertArrayHasKey('sliders', $errors);
        [, $errors] = graph_block_form::to_settings(['xmin' => '5'] + $data);
        $this->assertArrayHasKey('range', $errors);
        [, $errors] = graph_block_form::to_settings(['template' => 'line', 'points' => 'A;1;1'] + $data);
        $this->assertArrayHasKey('points', $errors);
    }

    /**
     * Stored settings are cleaned; the figure carries them for the script.
     */
    public function test_decode_and_render(): void {
        $this->resetAfterTest();
        $settings = graph::decode((string) json_encode(['template' => 'evil', 'term' => 'alert(1)', 'caption' => '<b>Hi</b>',
            'xmin' => 3, 'xmax' => 1]));
        $this->assertSame('function', $settings['template']);
        $this->assertSame('', $settings['term']);
        $this->assertSame('Hi', $settings['caption']);
        $this->assertSame(-6.0, (float) $settings['xmin']);

        $content = graph::encode(['template' => 'line', 'points' => [['name' => 'A', 'x' => 0, 'y' => 1],
            ['name' => 'B', 'x' => 2, 'y' => 2]], 'caption' => 'Slope'] + graph::defaults());
        $html = graph::render($content, 'jsxgraphcore.js', true);
        $this->assertStringContainsString('class="lu-graph lu-graph-static"', $html);
        $this->assertStringContainsString('data-library="jsxgraphcore.js"', $html);
        $this->assertStringContainsString('<figcaption>Slope</figcaption>', $html);
    }

    /**
     * Tasks: solved state, search for a solution, checks of the form.
     */
    public function test_tasks(): void {
        $this->resetAfterTest();
        $settings = ['targetpoints' => [['name' => 'S', 'x' => 2.0, 'y' => -1.0]]] + graph::defaults();
        $this->assertTrue(graph::has_task($settings));
        $this->assertFalse(graph::is_solved($settings));
        $solved = graph::solve($settings);
        $this->assertNotNull($solved);
        $this->assertTrue(graph::is_solved($solved));

        $line = ['template' => 'line', 'targetterm' => '2*x-1'] + graph::defaults();
        $solvedline = graph::solve($line);
        $this->assertNotNull($solvedline);
        $this->assertTrue(graph::is_solved($solvedline));
        $this->assertNull(graph::solve(['targetterm' => '0.3*x+0.1'] + $line));

        $points = ['template' => 'points', 'points' => [['name' => 'A', 'x' => 0.0, 'y' => 0.0]],
            'targetpoints' => [['name' => 'A', 'x' => 3.0, 'y' => 2.0]]] + graph::defaults();
        $this->assertTrue(graph::is_solved(graph::solve($points)));

        $data = ['template' => 'function', 'term' => 'a*(x-d)^2+e', 'sliders' => '', 'compare' => '',
            'xmin' => '-6', 'xmax' => '6', 'ymin' => '-6', 'ymax' => '6', 'targetpoints' => 'S ; 2 ; -1'];
        [$formsettings, $errors] = graph_block_form::to_settings($data);
        $this->assertSame([], $errors);
        $this->assertCount(1, $formsettings['targetpoints']);
        [, $errors] = graph_block_form::to_settings(['targetpoints' => 'S ; 0 ; 0'] + $data);
        $this->assertSame(get_string('graph:alreadysolved', 'mod_learningunit'), $errors['targetpoints']);
        [, $errors] = graph_block_form::to_settings(['targetpoints' => 'S ; 0,05 ; 0,123'] + $data);
        $this->assertSame(get_string('graph:notsolvable', 'mod_learningunit'), $errors['targetpoints']);
        [, $errors] = graph_block_form::to_settings(['template' => 'line', 'points' => "A;-2;-1\nB;2;1", 'targetterm' => 'x^2']
            + $data);
        $this->assertSame(get_string('graph:notlinear', 'mod_learningunit'), $errors['targetterm']);
    }

    /**
     * The AI answer becomes cleaned settings; an unsolvable task is dropped.
     */
    public function test_ai(): void {
        $this->resetAfterTest();
        $prompt = ai_assistant::build_graph_prompt('Parabola', 'Class 9', 'Page text');
        $this->assertStringContainsString("<page_content>\nPage text\n</page_content>", $prompt);
        $this->assertStringEndsWith("<teacher_request>\nParabola\n</teacher_request>", $prompt);

        $answer = 'Here: {"template": "function", "term": "a*(x-d)^2+e", "task": "Move the vertex", '
            . '"targetpoints": [{"name": "S", "x": 2, "y": -1}], "xmin": -6, "xmax": 6, "ymin": -6, "ymax": 6}';
        $settings = ai_assistant::parse_graph($answer);
        $this->assertSame(['a', 'd', 'e'], array_column($settings['sliders'], 'name'));
        $this->assertCount(1, $settings['targetpoints']);
        $this->assertSame('Move the vertex', $settings['task']);

        $unsolvable = str_replace('"x": 2, "y": -1', '"x": 0.05, "y": 0.123', $answer);
        $this->assertSame([], ai_assistant::parse_graph($unsolvable)['targetpoints']);
        $this->assertNull(ai_assistant::parse_graph('no graph'));
        $this->assertNull(ai_assistant::parse_graph('{"template": "line", "points": []}'));
    }

    /**
     * Graphs go into the SCORM package together with JSXGraph.
     */
    public function test_scorm(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Graph');
        $blockid = $manager->add_block($pageid, block_types::GRAPH);
        $manager->update_block($blockid, graph::encode(graph::defaults()), FORMAT_PLAIN);

        $zipfile = (new scorm_export($unit, $context, $course))->export();
        $dir = make_request_directory();
        get_file_packer('application/zip')->extract_to_pathname($zipfile, $dir);
        $this->assertFileExists($dir . '/jsxgraphcore.js');
        $this->assertFileExists($dir . '/graph.js');
        $this->assertStringContainsString('<script src="graph.js"></script>', file_get_contents($dir . '/index.html'));
        $this->assertStringContainsString('graph.js', file_get_contents($dir . '/imsmanifest.xml'));
    }
}
