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
 * Copy questions between question banks with Moodle XML.
 *
 * Moodle XML keeps all question types, their answers, hints and files. It is used to copy
 * the questions of a unit into the course question bank and inside .lu.zip packages.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_transfer {
    /** @var string Messages of the last import, for example why STACK marked a question as broken. */
    public static string $lastmessages = '';

    /**
     * Load the libraries for question import and export.
     */
    private static function require_libraries(): void {
        global $CFG;
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/question/format.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
    }

    /**
     * Export questions as Moodle XML, in the given order.
     *
     * The caller checks that the user may use the questions.
     *
     * @param int[] $questionids Question ids (latest versions).
     * @param \stdClass $course The course.
     * @return string XML, empty if there are no questions.
     */
    public static function export_xml(array $questionids, \stdClass $course): string {
        self::require_libraries();
        if (!$questionids) {
            return '';
        }
        $questions = [];
        foreach ($questionids as $questionid) {
            $questions[] = \question_bank::load_question_data((int) $questionid);
        }
        $format = new \qformat_xml();
        $format->setCourse($course);
        $format->setQuestions($questions);
        $format->setCattofile(false);
        $format->setContexttofile(false);
        if (!$format->exportpreprocess()) {
            throw new \moodle_exception('error:questionexport', 'mod_learningunit');
        }
        $xml = (string) $format->exportprocess(false);
        // STACK stores whether a question was broken on this site, for example because Maxima was missing.
        // The target site checks the question again on import, so the flag is not carried over.
        return str_replace('<isbroken>1</isbroken>', '<isbroken>0</isbroken>', $xml);
    }

    /**
     * Import Moodle XML into a question category.
     *
     * @param string $xml The Moodle XML.
     * @param \stdClass $category Target category (in a module context).
     * @param \stdClass $course The course.
     * @param bool $stoponerror Whether one faulty question stops the whole import.
     * @return int[] Ids of the new questions, in the order of the XML.
     * @throws \moodle_exception If the import fails.
     */
    public static function import_xml(
        string $xml,
        \stdClass $category,
        \stdClass $course,
        bool $stoponerror = true,
    ): array {
        self::require_libraries();
        $dir = make_request_directory();
        $filename = $dir . '/questions.xml';
        file_put_contents($filename, $xml);

        $context = \context::instance_by_id($category->contextid);
        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($course);
        $format->setFilename($filename);
        $format->setRealfilename('questions.xml');
        $format->setMatchgrades('nearest');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror($stoponerror);
        // With progress output, question types such as STACK print the reasons for their errors.
        $format->set_display_progress(true);

        // The import writes its messages to the page; they are collected and only shown on errors.
        ob_start();
        try {
            $ok = $format->importpreprocess() && $format->importprocess() && $format->importpostprocess();
        } finally {
            $messages = self::clean_messages((string) ob_get_clean());
        }
        self::$lastmessages = $messages;
        if (!$ok) {
            throw new \moodle_exception('error:questionimport', 'mod_learningunit', '', $messages);
        }
        return array_map('intval', $format->questionids);
    }

    /**
     * Error messages of an import as plain text, without the quoted question text and progress messages.
     *
     * @param string $output HTML output of the import.
     * @return string
     */
    private static function clean_messages(string $output): string {
        $output = preg_replace('~<blockquote>.*?</blockquote>~s', ' ', $output);
        $output = str_replace(['<br />', '<br>', '</div>', '</p>'], "\n", $output);
        $lines = [];
        $parsing = get_string('parsingquestions', 'question');
        $importing = \core_text::substr(get_string('importingquestions', 'question', 0), 0, 10);
        foreach (explode("\n", html_entity_decode(strip_tags($output), ENT_QUOTES, 'UTF-8')) as $line) {
            $line = trim(preg_replace('~\s+~u', ' ', $line));
            // Progress messages and the numbered list of imported questions are left out.
            $isprogress = str_starts_with($line, $parsing) || str_starts_with($line, $importing)
                || preg_match('~^\d+\.\s~', $line);
            if ($line !== '' && !$isprogress) {
                $lines[] = $line;
            }
        }
        return \core_text::substr(implode("\n", array_unique($lines)), 0, 2000);
    }

    /**
     * Create a question category below the top category of a context.
     *
     * @param \context $context The context of the question bank.
     * @param string $name Name of the category.
     * @return \stdClass The category record.
     */
    public static function create_category(\context $context, string $name): \stdClass {
        global $DB;
        self::require_libraries();
        $top = question_get_top_category($context->id, true);
        $name = \core_text::substr(trim($name) !== '' ? trim($name) : get_string('modulename', 'mod_learningunit'), 0, 255);
        $categoryid = (new \core_question\category_manager())->add_category($top->id . ',' . $context->id, $name, '');
        return $DB->get_record('question_categories', ['id' => $categoryid], '*', MUST_EXIST);
    }

    /**
     * Question banks of the course into which the user may add questions.
     *
     * @param \stdClass $course The course.
     * @return array Course module id => name; the shared bank of the course (system type) first.
     */
    public static function get_target_banks(\stdClass $course): array {
        $helper = \core_question\local\bank\question_bank_helper::class;
        $modname = $helper::get_default_question_bank_activity_name();
        $system = $helper::get_default_open_instance_system_type($course);
        $banks = [];
        foreach (get_fast_modinfo($course)->get_instances_of($modname) as $cm) {
            if ($cm->deletioninprogress) {
                continue;
            }
            $context = \context_module::instance($cm->id);
            if (!has_capability('moodle/question:add', $context)) {
                continue;
            }
            $banks[(int) $cm->id] = $cm->get_formatted_name();
        }
        if ($system && isset($banks[(int) $system->id])) {
            $banks = [(int) $system->id => $banks[(int) $system->id]] + $banks;
        }
        return $banks;
    }

    /**
     * Copy the questions of a unit into a question bank of the course.
     *
     * A new category named after the unit is created there. Repeated copies create new copies.
     *
     * @param \stdClass $unit The learning unit.
     * @param \context_module $context The module context of the unit.
     * @param \stdClass $course The course.
     * @param int $bankcmid Course module of the target bank; 0 for the shared bank of the course (created if missing).
     * @return array ['count' => int copied questions, 'bankcmid' => int course module of the target bank]
     * @throws \moodle_exception If there are no questions or the user may not add questions there.
     */
    public static function copy_to_course_bank(
        \stdClass $unit,
        \context_module $context,
        \stdClass $course,
        int $bankcmid = 0
    ): array {
        $questions = (new question_blocks($context))->get_latest_questions();
        if (!$questions) {
            throw new \moodle_exception('noquestionsinbank', 'mod_learningunit');
        }
        $helper = \core_question\local\bank\question_bank_helper::class;
        if ($bankcmid) {
            $bank = get_fast_modinfo($course)->get_cm($bankcmid);
            if ($bank->modname !== $helper::get_default_question_bank_activity_name()) {
                throw new \moodle_exception('error:invalidbank', 'mod_learningunit');
            }
        } else {
            $bank = $helper::get_default_open_instance_system_type($course, true);
        }
        $bankcontext = \context_module::instance($bank->id);
        require_capability('moodle/question:add', $bankcontext);

        $xml = self::export_xml(array_map(fn($question) => (int) $question->questionid, array_values($questions)), $course);
        $category = self::create_category($bankcontext, format_string($unit->name, true, ['context' => $context]));
        $newids = self::import_xml($xml, $category, $course);
        return ['count' => count($newids), 'bankcmid' => (int) $bank->id];
    }
}
