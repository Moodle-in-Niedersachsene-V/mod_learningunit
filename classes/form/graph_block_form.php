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

namespace mod_learningunit\form;

use mod_learningunit\local\block_layout;
use mod_learningunit\local\block_types;
use mod_learningunit\local\graph;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for an interactive graph: template, term with sliders or points, and the visible part of the plane.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class graph_block_form extends \moodleform {
    /**
     * Define the form.
     */
    protected function definition(): void {
        $mform = $this->_form;

        foreach (['id', 'pageid', 'blockid'] as $name) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, PARAM_INT);
        }
        $mform->addElement('hidden', 'type', block_types::GRAPH);
        $mform->setType('type', PARAM_ALPHA);

        $mform->addElement('header', 'blockheader', block_types::get_name(block_types::GRAPH));
        $templates = [];
        foreach (graph::TEMPLATES as $template) {
            $templates[$template] = get_string('graph:template_' . $template, 'mod_learningunit');
        }
        $mform->addElement('select', 'template', get_string('graph:template', 'mod_learningunit'), $templates);
        $mform->addHelpButton('template', 'graph:template', 'mod_learningunit');

        $mform->addElement('text', 'caption', get_string('graph:caption', 'mod_learningunit'), ['size' => 60]);
        $mform->setType('caption', PARAM_TEXT);
        $mform->addHelpButton('caption', 'graph:caption', 'mod_learningunit');

        $mform->addElement('text', 'term', get_string('graph:term', 'mod_learningunit'), ['size' => 40]);
        $mform->setType('term', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('term', 'graph:term', 'mod_learningunit');
        $mform->hideIf('term', 'template', 'neq', graph::TEMPLATE_FUNCTION);

        $mform->addElement('textarea', 'sliders', get_string('graph:sliders', 'mod_learningunit'), [
            'rows' => 4,
            'cols' => 40,
            'class' => 'font-monospace',
        ]);
        $mform->setType('sliders', PARAM_RAW);
        $mform->addHelpButton('sliders', 'graph:sliders', 'mod_learningunit');
        $mform->hideIf('sliders', 'template', 'neq', graph::TEMPLATE_FUNCTION);

        $mform->addElement('text', 'compare', get_string('graph:compare', 'mod_learningunit'), ['size' => 40]);
        $mform->setType('compare', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('compare', 'graph:compare', 'mod_learningunit');
        $mform->hideIf('compare', 'template', 'neq', graph::TEMPLATE_FUNCTION);

        $mform->addElement('textarea', 'points', get_string('graph:points', 'mod_learningunit'), [
            'rows' => 4,
            'cols' => 40,
            'class' => 'font-monospace',
        ]);
        $mform->setType('points', PARAM_RAW);
        $mform->addHelpButton('points', 'graph:points', 'mod_learningunit');
        $mform->hideIf('points', 'template', 'eq', graph::TEMPLATE_FUNCTION);

        $mform->addElement('advcheckbox', 'draggable', get_string('graph:draggable', 'mod_learningunit'));
        $mform->addHelpButton('draggable', 'graph:draggable', 'mod_learningunit');
        $mform->hideIf('draggable', 'template', 'neq', graph::TEMPLATE_POINTS);

        $range = [];
        foreach (['xmin', 'xmax', 'ymin', 'ymax'] as $key) {
            $range[] = $mform->createElement('text', $key, get_string('graph:' . $key, 'mod_learningunit'), ['size' => 5]);
        }
        $mform->addGroup($range, 'range', get_string('graph:range', 'mod_learningunit'), ' ', false);
        foreach (['xmin', 'xmax', 'ymin', 'ymax'] as $key) {
            $mform->setType($key, PARAM_RAW_TRIMMED);
        }
        $mform->addHelpButton('range', 'graph:range', 'mod_learningunit');
        $mform->addElement('advcheckbox', 'grid', get_string('graph:grid', 'mod_learningunit'));

        block_layout::add_form_element($mform);

        $this->add_action_buttons();
    }

    /**
     * Settings from the submitted form.
     *
     * @param \stdClass|array $data Submitted data.
     * @return array Settings and errors by field.
     */
    public static function to_settings($data): array {
        $data = (array) $data;
        $errors = [];
        $template = in_array($data['template'] ?? '', graph::TEMPLATES, true) ? $data['template'] : graph::TEMPLATE_FUNCTION;
        $settings = [
            'template' => $template,
            'caption' => (string) ($data['caption'] ?? ''),
            'draggable' => !empty($data['draggable']),
            'grid' => !empty($data['grid']),
            'sliders' => [],
            'points' => [],
            'term' => '',
            'compare' => '',
        ];
        foreach (['xmin', 'xmax', 'ymin', 'ymax'] as $key) {
            $value = str_replace(',', '.', trim((string) ($data[$key] ?? '')));
            if (!is_numeric($value)) {
                $errors['range'] = get_string('graph:invalidrange', 'mod_learningunit');
                continue;
            }
            $settings[$key] = (float) $value;
        }
        if (!isset($errors['range']) && ($settings['xmin'] >= $settings['xmax'] || $settings['ymin'] >= $settings['ymax'])) {
            $errors['range'] = get_string('graph:invalidrange', 'mod_learningunit');
        }
        if ($template === graph::TEMPLATE_FUNCTION) {
            $settings['term'] = graph::normalise_term((string) ($data['term'] ?? ''));
            $parsed = graph::parse_sliders((string) ($data['sliders'] ?? ''));
            if ($parsed['errors']) {
                $errors['sliders'] = implode('<br>', array_map('s', $parsed['errors']));
            }
            $settings['sliders'] = graph::add_missing_sliders($settings['term'], $parsed['sliders']);
            $names = array_column($settings['sliders'], 'name');
            if ($settings['term'] === '') {
                $errors['term'] = get_string('required');
            } else if ($error = graph::check_term($settings['term'], $names)) {
                $errors['term'] = $error;
            } else {
                $used = graph::used_parameters(graph::parse($settings['term'], $names));
                $unused = array_diff($names, $used);
                if ($unused && !isset($errors['sliders'])) {
                    $errors['sliders'] = get_string('graph:unusedslider', 'mod_learningunit', implode(', ', $unused));
                }
            }
            $settings['compare'] = graph::normalise_term((string) ($data['compare'] ?? ''));
            if ($error = graph::check_term($settings['compare'], [])) {
                $errors['compare'] = $error;
            }
        } else {
            $parsed = graph::parse_points((string) ($data['points'] ?? ''));
            $settings['points'] = $parsed['points'];
            if ($parsed['errors']) {
                $errors['points'] = implode('<br>', array_map('s', $parsed['errors']));
            } else if ($template === graph::TEMPLATE_LINE && count($parsed['points']) !== 2) {
                $errors['points'] = get_string('graph:twopoints', 'mod_learningunit');
            } else if (!$parsed['points']) {
                $errors['points'] = get_string('required');
            }
        }
        return [$settings, $errors];
    }

    /**
     * Check the settings.
     *
     * @param array $data Submitted data.
     * @param array $files Uploaded files.
     * @return array Errors.
     */
    public function validation($data, $files): array {
        return parent::validation($data, $files) + self::to_settings($data)[1];
    }
}
