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

use mod_learningunit\local\attempt_manager;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\question_blocks;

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
        FEATURE_GRADE_HAS_GRADE => true,
        FEATURE_GRADE_OUTCOMES => false,
        FEATURE_BACKUP_MOODLE2 => true,
        FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_USES_QUESTIONS => true,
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
    $data->completionend = empty($data->completionend) ? 0 : 1;
    $data->requireanswered = empty($data->requireanswered) ? 0 : 1;
    $data->navigation = (int) ($data->navigation ?? 0) === \mod_learningunit\local\navigation::FREE ? 1 : 0;
    $data->grade = isset($data->grade) ? max(0, (int) $data->grade) : 100;
    $data->id = $DB->insert_record('learningunit', $data);
    learningunit_grade_item_update($data);
    return $data->id;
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
    $data->completionend = empty($data->completionend) ? 0 : 1;
    $data->requireanswered = empty($data->requireanswered) ? 0 : 1;
    $data->navigation = (int) ($data->navigation ?? 0) === \mod_learningunit\local\navigation::FREE ? 1 : 0;
    $data->grade = isset($data->grade) ? max(0, (int) $data->grade) : 100;
    $DB->update_record('learningunit', $data);
    $unit = $DB->get_record('learningunit', ['id' => $data->id], '*', MUST_EXIST);
    $unit->cmidnumber = $data->cmidnumber ?? '';
    learningunit_grade_item_update($unit);
    learningunit_update_grades($unit);
    return true;
}

/**
 * Delete a learning unit with all its pages, blocks, attempts and progress records.
 *
 * Files and the question bank of the module context are removed by Moodle
 * together with the module context.
 *
 * @param int $id The instance id.
 * @return bool
 */
function learningunit_delete_instance($id) {
    global $DB;
    $unit = $DB->get_record('learningunit', ['id' => $id]);
    if (!$unit) {
        return false;
    }
    $cm = get_coursemodule_from_instance('learningunit', $id, $unit->course);
    if ($cm) {
        $context = context_module::instance($cm->id);
        (new attempt_manager($unit, $context))->delete_all_attempts();
        (new question_blocks($context))->delete_all_references();
    }
    learningunit_grade_item_delete($unit);
    $pageids = $DB->get_fieldset_select('learningunit_page', 'id', 'learningunitid = ?', [$id]);
    if ($pageids) {
        [$insql, $params] = $DB->get_in_or_equal($pageids);
        $DB->delete_records_select('learningunit_block', "pageid $insql", $params);
    }
    $DB->delete_records('learningunit_progress', ['learningunitid' => $id]);
    \mod_learningunit\local\textentry::delete_for_unit((int) $id);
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
        'id, name, intro, introformat, completionallpages, completionend'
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
        $info->customdata['customcompletionrules']['completionend'] = $unit->completionend;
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
    if (!empty($cm->customdata['customcompletionrules']['completionend'])) {
        $descriptions[] = get_string('completionend', 'mod_learningunit');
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
    if (!$cm) {
        return;
    }
    if (has_capability('mod/learningunit:reviewtexts', $cm->context)) {
        $node->add(
            get_string('textentry:overview', 'mod_learningunit'),
            new moodle_url('/mod/learningunit/texts.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'mod_learningunit_texts',
            new pix_icon('i/report', '')
        );
    }
    if (!has_capability('mod/learningunit:manage', $cm->context)) {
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
    if (has_capability('moodle/question:add', $cm->context)) {
        $node->add(
            get_string('questionbank', 'mod_learningunit'),
            new moodle_url('/question/edit.php', ['cmid' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'mod_learningunit_questionbank',
            new pix_icon('i/questions', '')
        );
    }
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
    $mform->addHelpButton('reset_learningunit_progress', 'resetprogress', 'mod_learningunit');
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
    $units = $DB->get_records('learningunit', ['course' => $data->courseid]);
    foreach ($units as $unit) {
        $cm = get_coursemodule_from_instance('learningunit', $unit->id, $unit->course);
        if ($cm) {
            (new attempt_manager($unit, context_module::instance($cm->id)))->delete_all_attempts();
        }
        $DB->delete_records('learningunit_progress', ['learningunitid' => $unit->id]);
        \mod_learningunit\local\textentry::delete_for_unit((int) $unit->id);
        learningunit_grade_item_update($unit, 'reset');
    }
    return [[
        'component' => get_string('modulenameplural', 'mod_learningunit'),
        'item' => get_string('resetprogress', 'mod_learningunit'),
        'error' => false,
    ]];
}

/**
 * Create or update the grade item of a learning unit.
 *
 * @param stdClass $unit The learningunit record (cmidnumber optional).
 * @param array|object|string|null $grades Grades, or 'reset' to reset all grades.
 * @return int GRADE_UPDATE_OK or an error code.
 */
function learningunit_grade_item_update($unit, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = ['itemname' => $unit->name];
    if (isset($unit->cmidnumber)) {
        $params['idnumber'] = $unit->cmidnumber;
    }
    if (!empty($unit->grade) && $unit->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = $unit->grade;
        $params['grademin'] = 0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/learningunit', $unit->course, 'mod', 'learningunit', $unit->id, 0, $grades, $params);
}

/**
 * Delete the grade item of a learning unit.
 *
 * @param stdClass $unit The learningunit record.
 * @return int GRADE_UPDATE_OK or an error code.
 */
function learningunit_grade_item_delete($unit) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/learningunit', $unit->course, 'mod', 'learningunit', $unit->id, 0, null, ['deleted' => 1]);
}

/**
 * Grades of the users: achieved marks scaled to the maximum grade of the unit.
 *
 * @param stdClass $unit The learningunit record.
 * @param int $userid One user, or 0 for all users.
 * @return array User id => grade object.
 */
function learningunit_get_user_grades($unit, $userid = 0) {
    global $DB;
    $conditions = ['learningunitid' => $unit->id];
    if ($userid) {
        $conditions['userid'] = $userid;
    }
    $grades = [];
    foreach ($DB->get_records('learningunit_attempt', $conditions) as $attempt) {
        if ((float) $attempt->maxgrades <= 0) {
            continue;
        }
        $grades[$attempt->userid] = (object) [
            'userid' => (int) $attempt->userid,
            'rawgrade' => (float) $attempt->sumgrades / (float) $attempt->maxgrades * (float) $unit->grade,
            'dategraded' => $attempt->timemodified,
            'datesubmitted' => $attempt->timemodified,
        ];
    }
    return $grades;
}

/**
 * Push the grades of a learning unit to the gradebook.
 *
 * @param stdClass $unit The learningunit record.
 * @param int $userid One user, or 0 for all users.
 * @param bool $nullifnone Write an empty grade if the user has none.
 */
function learningunit_update_grades($unit, $userid = 0, $nullifnone = true) {
    if (empty($unit->grade)) {
        learningunit_grade_item_update($unit);
        return;
    }
    $grades = learningunit_get_user_grades($unit, $userid);
    if ($grades) {
        learningunit_grade_item_update($unit, $grades);
    } else if ($userid && $nullifnone) {
        learningunit_grade_item_update($unit, (object) ['userid' => $userid, 'rawgrade' => null]);
    } else {
        learningunit_grade_item_update($unit);
    }
}

/**
 * Serve files of questions used in a learning unit attempt.
 *
 * Learners get the files of their own attempt; users who may manage the unit
 * get the files of every attempt.
 *
 * @param stdClass $course The course.
 * @param context $context The context of the question files.
 * @param string $component The component of the files.
 * @param string $filearea The file area.
 * @param int $qubaid The question usage id.
 * @param int $slot The slot in the usage.
 * @param array $args The remaining path: itemid, path, filename.
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options.
 */
function learningunit_question_pluginfile(
    $course,
    $context,
    $component,
    $filearea,
    $qubaid,
    $slot,
    $args,
    $forcedownload,
    array $options = []
) {
    global $DB, $USER;

    $attempt = $DB->get_record('learningunit_attempt', ['uniqueid' => $qubaid]);
    if (!$attempt) {
        send_file_not_found();
    }
    $unit = $DB->get_record('learningunit', ['id' => $attempt->learningunitid], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('learningunit', $unit->id, $unit->course, false, MUST_EXIST);
    require_login($course, false, $cm);
    $modulecontext = context_module::instance($cm->id);
    if ((int) $attempt->userid !== (int) $USER->id) {
        require_capability('mod/learningunit:manage', $modulecontext);
    }

    $manager = new attempt_manager($unit, $modulecontext);
    $quba = $manager->load_usage($attempt);
    if (!$quba->check_file_access($slot, $manager->get_display_options(), $component, $filearea, $args, $forcedownload)) {
        send_file_not_found();
    }

    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, $component, $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Whether questions are used in attempts of learning units.
 *
 * Moodle asks this before it deletes a question; a used question is only hidden.
 *
 * @param int[] $questionids Question ids.
 * @return bool
 */
function mod_learningunit_questions_in_use(array $questionids): bool {
    global $CFG;
    require_once($CFG->dirroot . '/question/engine/lib.php');
    return question_engine::questions_in_use(
        $questionids,
        new qubaid_join('{learningunit_attempt} la', 'la.uniqueid')
    );
}

/**
 * Serves files of questions shown in the print view of a page (question_rewrite_question_preview_urls).
 *
 * Only teachers who may manage the unit print; the question must be used by a block of this unit.
 *
 * @param context $previewcontext Module context of the unit.
 * @param int $questionid Question id.
 * @param context $filecontext Context of the question files.
 * @param string $filecomponent Component of the files.
 * @param string $filearea File area.
 * @param array $args Remaining path: itemid, path, filename.
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options.
 */
function mod_learningunit_question_preview_pluginfile(
    $previewcontext,
    $questionid,
    $filecontext,
    $filecomponent,
    $filearea,
    $args,
    $forcedownload,
    array $options = []
): void {
    global $DB;

    if (!$previewcontext instanceof context_module) {
        send_file_not_found();
    }
    [$context, $course, $cm] = get_context_info_array($previewcontext->id);
    require_login($course, false, $cm);
    require_capability('mod/learningunit:manage', $previewcontext);

    // The question must belong to the context of the files.
    $sql = 'SELECT q.id
              FROM {question} q
              JOIN {question_versions} qv ON qv.questionid = q.id
              JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
              JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
             WHERE q.id = :id AND qc.contextid = :contextid';
    if (!$DB->record_exists_sql($sql, ['id' => (int) $questionid, 'contextid' => $filecontext->id])) {
        send_file_not_found();
    }

    // The question must be used on a page of this unit.
    $unit = $DB->get_record('learningunit', ['id' => $cm->instance], '*', MUST_EXIST);
    $manager = new \mod_learningunit\local\content_manager($unit, $previewcontext);
    $references = new \mod_learningunit\local\question_blocks($previewcontext);
    $used = false;
    foreach ($manager->get_all_question_blocks() as $block) {
        if ((int) $references->get_questionid((int) $block->id) === (int) $questionid) {
            $used = true;
            break;
        }
    }
    if (!$used) {
        send_file_not_found();
    }

    $itemid = (int) array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($filecontext->id, $filecomponent, $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
