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

/**
 * Library functions for mod_learningunit.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_learningunit\local\content_manager;

/**
 * Features supported by the learning unit.
 *
 * @param string $feature FEATURE_xx constant.
 * @return mixed True or a value if supported, null if unknown.
 */
function learningunit_supports($feature) {
    return match ($feature) {
        FEATURE_MOD_ARCHETYPE => MOD_ARCHETYPE_OTHER,
        FEATURE_GROUPS => false,
        FEATURE_GROUPINGS => false,
        FEATURE_MOD_INTRO => true,
        FEATURE_COMPLETION_TRACKS_VIEWS => true,
        FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GRADE_HAS_GRADE => false,
        FEATURE_GRADE_OUTCOMES => false,
        FEATURE_BACKUP_MOODLE2 => true,
        FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_INTERACTIVECONTENT,
        default => null,
    };
}

/**
 * Add a new learning unit.
 *
 * @param stdClass $data Form data.
 * @param mod_learningunit_mod_form|null $mform The form.
 * @return int The new instance id.
 */
function learningunit_add_instance($data, $mform = null) {
    global $DB;
    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    $data->completionallpages = empty($data->completionallpages) ? 0 : 1;
    return $DB->insert_record('learningunit', $data);
}

/**
 * Update a learning unit.
 *
 * @param stdClass $data Form data.
 * @param mod_learningunit_mod_form|null $mform The form.
 * @return bool
 */
function learningunit_update_instance($data, $mform = null) {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    $data->completionallpages = empty($data->completionallpages) ? 0 : 1;
    return $DB->update_record('learningunit', $data);
}

/**
 * Delete a learning unit with all its pages, blocks and progress records.
 *
 * Files are removed by Moodle together with the module context.
 *
 * @param int $id The instance id.
 * @return bool
 */
function learningunit_delete_instance($id) {
    global $DB;
    if (!$DB->record_exists('learningunit', ['id' => $id])) {
        return false;
    }
    $pageids = $DB->get_fieldset_select('learningunit_page', 'id', 'learningunitid = ?', [$id]);
    if ($pageids) {
        [$insql, $params] = $DB->get_in_or_equal($pageids);
        $DB->delete_records_select('learningunit_block', "pageid $insql", $params);
    }
    $DB->delete_records('learningunit_progress', ['learningunitid' => $id]);
    $DB->delete_records('learningunit_page', ['learningunitid' => $id]);
    $DB->delete_records('learningunit', ['id' => $id]);
    return true;
}

/**
 * Data for the course page, including the custom completion rule.
 *
 * @param stdClass $coursemodule The course module record.
 * @return cached_cm_info|false
 */
function learningunit_get_coursemodule_info($coursemodule) {
    global $DB;
    $unit = $DB->get_record(
        'learningunit',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionallpages'
    );
    if (!$unit) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $unit->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('learningunit', $unit, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionallpages'] = $unit->completionallpages;
    }
    return $info;
}

/**
 * Descriptions of the active custom completion rules.
 *
 * @param cm_info|stdClass $cm The course module.
 * @return string[]
 */
function mod_learningunit_get_completion_active_rule_descriptions($cm) {
    if (empty($cm->customdata['customcompletionrules']) || $cm->completion != COMPLETION_TRACKING_AUTOMATIC) {
        return [];
    }
    $descriptions = [];
    if (!empty($cm->customdata['customcompletionrules']['completionallpages'])) {
        $descriptions[] = get_string('completionallpages', 'mod_learningunit');
    }
    return $descriptions;
}

/**
 * Add the editor link to the activity navigation.
 *
 * @param settings_navigation $settingsnav The settings navigation.
 * @param navigation_node $node The node of this activity.
 */
function learningunit_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $node): void {
    $cm = $settingsnav->get_page()->cm;
    if (!$cm || !has_capability('mod/learningunit:manage', $cm->context)) {
        return;
    }
    $node->add(
        get_string('editunit', 'mod_learningunit'),
        new moodle_url('/mod/learningunit/edit.php', ['id' => $cm->id]),
        navigation_node::TYPE_SETTING,
        null,
        'mod_learningunit_edit',
        new pix_icon('t/edit', '')
    );
}

/**
 * File areas for the file browser.
 *
 * @param stdClass $course The course.
 * @param stdClass $cm The course module.
 * @param context $context The module context.
 * @return array
 */
function learningunit_get_file_areas($course, $cm, $context) {
    return [content_manager::FILEAREA_BLOCK => get_string('filearea_block', 'mod_learningunit')];
}

/**
 * Serve the files of the blocks.
 *
 * @param stdClass $course The course.
 * @param stdClass $cm The course module.
 * @param context $context The context.
 * @param string $filearea The file area.
 * @param array $args The remaining path: itemid, path, filename.
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options.
 * @return bool False if the file was not found.
 */
function learningunit_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }
    require_login($course, true, $cm);
    if (!has_capability('mod/learningunit:view', $context)) {
        return false;
    }
    if ($filearea !== content_manager::FILEAREA_BLOCK) {
        return false;
    }

    $blockid = (int) array_shift($args);
    $sql = 'SELECT b.id
              FROM {learningunit_block} b
              JOIN {learningunit_page} p ON p.id = b.pageid
             WHERE b.id = :blockid AND p.learningunitid = :learningunitid';
    if (!$DB->record_exists_sql($sql, ['blockid' => $blockid, 'learningunitid' => $cm->instance])) {
        return false;
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_learningunit', $filearea, $blockid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, null, 0, $forcedownload, $options);
}

/**
 * Elements for the course reset form.
 *
 * @param MoodleQuickForm $mform The form.
 */
function learningunit_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'learningunitheader', get_string('modulenameplural', 'mod_learningunit'));
    $mform->addElement('advcheckbox', 'reset_learningunit_progress', get_string('resetprogress', 'mod_learningunit'));
}

/**
 * Defaults for the course reset form.
 *
 * @param stdClass $course The course.
 * @return array
 */
function learningunit_reset_course_form_defaults($course) {
    return ['reset_learningunit_progress' => 1];
}

/**
 * Delete user data on course reset.
 *
 * @param stdClass $data Reset form data.
 * @return array Status messages.
 */
function learningunit_reset_userdata($data) {
    global $DB;
    if (empty($data->reset_learningunit_progress)) {
        return [];
    }
    $unitids = $DB->get_fieldset_select('learningunit', 'id', 'course = ?', [$data->courseid]);
    if ($unitids) {
        [$insql, $params] = $DB->get_in_or_equal($unitids);
        $DB->delete_records_select('learningunit_progress', "learningunitid $insql", $params);
    }
    return [[
        'component' => get_string('modulenameplural', 'mod_learningunit'),
        'item' => get_string('resetprogress', 'mod_learningunit'),
        'error' => false,
    ]];
}
