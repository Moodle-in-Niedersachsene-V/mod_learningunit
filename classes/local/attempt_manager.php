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
 * The question attempt of a user in a learning unit.
 *
 * Each user has one attempt with one question usage. Question blocks get a
 * slot in the usage the first time the user sees them; the map block id =>
 * slot is kept in the attempt (layout). Questions use the behaviour
 * "interactive with multiple tries", so learners check each answer and get
 * feedback right away.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_manager {
    /** @var string Question behaviour of the unit. */
    public const BEHAVIOUR = 'interactive';

    /**
     * Create the attempt manager.
     *
     * @param \stdClass $learningunit The learningunit record.
     * @param \context_module $context The module context.
     */
    public function __construct(
        /** @var \stdClass The learningunit record. */
        private readonly \stdClass $learningunit,
        /** @var \context_module The module context. */
        private readonly \context_module $context,
    ) {
        global $CFG;
        require_once($CFG->dirroot . '/question/engine/lib.php');
        require_once($CFG->dirroot . '/mod/learningunit/lib.php');
    }

    /**
     * The attempt of a user, or null if the user has none yet.
     *
     * @param int $userid The user id.
     * @return \stdClass|null
     */
    public function get_attempt(int $userid): ?\stdClass {
        global $DB;
        $attempt = $DB->get_record('learningunit_attempt', ['learningunitid' => $this->learningunit->id, 'userid' => $userid]);
        return $attempt ?: null;
    }

    /**
     * The attempt of a user; it is created with an empty question usage if needed.
     *
     * @param int $userid The user id.
     * @return \stdClass
     */
    public function get_or_create_attempt(int $userid): \stdClass {
        global $DB;
        $attempt = $this->get_attempt($userid);
        if ($attempt) {
            return $attempt;
        }
        $transaction = $DB->start_delegated_transaction();
        $quba = \question_engine::make_questions_usage_by_activity('mod_learningunit', $this->context);
        $quba->set_preferred_behaviour(self::BEHAVIOUR);
        \question_engine::save_questions_usage_by_activity($quba);
        $now = time();
        $attempt = (object) [
            'learningunitid' => $this->learningunit->id,
            'userid' => $userid,
            'uniqueid' => $quba->get_id(),
            'layout' => '{}',
            'sumgrades' => 0,
            'maxgrades' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $attempt->id = $DB->insert_record('learningunit_attempt', $attempt);
        $transaction->allow_commit();
        return $attempt;
    }

    /**
     * Load the question usage of an attempt.
     *
     * Older versions could delete a question that an attempt still used (for example
     * the previous question of an edited worksheet). Such a usage cannot be loaded any
     * more, so the attempt is started again; $attempt is replaced by the new attempt.
     *
     * @param \stdClass $attempt The attempt; replaced if it had to be started again.
     * @return \question_usage_by_activity
     */
    public function load_usage(\stdClass &$attempt): \question_usage_by_activity {
        global $DB;
        $sql = 'SELECT 1
                  FROM {question_attempts} qa
             LEFT JOIN {question} q ON q.id = qa.questionid
                 WHERE qa.questionusageid = :usageid AND q.id IS NULL';
        if ($DB->record_exists_sql($sql, ['usageid' => $attempt->uniqueid])) {
            $userid = (int) $attempt->userid;
            $this->delete_attempt($userid);
            $attempt = $this->get_or_create_attempt($userid);
        }
        return \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
    }

    /**
     * Make sure the given question blocks have a started slot in the attempt.
     *
     * Blocks without a ready question are skipped.
     *
     * @param \stdClass $attempt The attempt; its layout is updated.
     * @param \question_usage_by_activity $quba The usage of the attempt.
     * @param \stdClass[] $blocks Question blocks.
     * @return int[] Block id => slot.
     */
    public function ensure_slots(\stdClass $attempt, \question_usage_by_activity $quba, array $blocks): array {
        global $DB;
        $layout = self::decode_layout($attempt->layout);
        $questionblocks = new question_blocks($this->context);
        $slots = [];
        $changed = false;

        foreach ($blocks as $block) {
            $blockid = (int) $block->id;
            $questionid = $questionblocks->get_questionid($blockid);
            // Keep the slot while the block shows the same question. If the teacher chose another
            // question or changed a worksheet, the block gets a new slot with the new question.
            $samequestion = isset($layout[$blockid])
                && (!$questionid || (int) $quba->get_question($layout[$blockid], false)->id === (int) $questionid);
            if ($samequestion) {
                $slots[$blockid] = $layout[$blockid];
                continue;
            }
            if (!$questionid) {
                continue;
            }
            $question = \question_bank::load_question($questionid);
            $slot = $quba->add_question($question, $question->defaultmark);
            $quba->start_question($slot);
            $layout[$blockid] = $slot;
            $slots[$blockid] = $slot;
            $changed = true;
        }

        if ($changed) {
            $transaction = $DB->start_delegated_transaction();
            \question_engine::save_questions_usage_by_activity($quba);
            $attempt->layout = json_encode($layout);
            $this->store_grades($attempt, $quba);
            $transaction->allow_commit();
        }
        return $slots;
    }

    /**
     * Process the answers of the current request and update the grade.
     *
     * @param \stdClass $attempt The attempt.
     * @param \question_usage_by_activity $quba The usage of the attempt.
     * @param array|null $postdata Submitted data; null reads the request (tests pass data).
     */
    public function process(\stdClass $attempt, \question_usage_by_activity $quba, ?array $postdata = null): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $quba->process_all_actions(time(), $postdata);
        \question_engine::save_questions_usage_by_activity($quba);
        $this->store_grades($attempt, $quba);
        $transaction->allow_commit();
        learningunit_update_grades($this->learningunit, (int) $attempt->userid);
    }

    /**
     * Whether all given slots are finished (answered correctly or no tries left).
     *
     * @param \question_usage_by_activity $quba The usage.
     * @param int[] $slots The slots.
     * @return bool
     */
    public function are_finished(\question_usage_by_activity $quba, array $slots): bool {
        foreach ($slots as $slot) {
            if (!$quba->get_question_state($slot)->is_finished()) {
                return false;
            }
        }
        return true;
    }

    /**
     * Result of the questions of one page, for page rules.
     *
     * @param \stdClass|null $attempt The attempt, null if the user has none.
     * @param \question_usage_by_activity|null $quba The usage of the attempt.
     * @param \stdClass[] $blocks The question blocks of the page.
     * @return array ['questions' => int usable questions, 'finished' => bool all finished, 'percent' => float]
     */
    public function get_page_result(?\stdClass $attempt, ?\question_usage_by_activity $quba, array $blocks): array {
        $layout = $attempt ? self::decode_layout($attempt->layout) : [];
        $references = new question_blocks($this->context);
        $questions = 0;
        $finished = true;
        $mark = 0.0;
        $max = 0.0;
        foreach ($blocks as $block) {
            $slot = $layout[(int) $block->id] ?? null;
            if (!$slot && !$references->get_questionid((int) $block->id)) {
                continue;
            }
            $questions++;
            if (!$slot || !$quba || !$quba->get_question_state($slot)->is_finished()) {
                $finished = false;
                continue;
            }
            $mark += (float) $quba->get_question_mark($slot);
            $max += (float) $quba->get_question_max_mark($slot);
        }
        return [
            'questions' => $questions,
            'finished' => $questions > 0 && $finished,
            'percent' => $max > 0 ? $mark * 100 / $max : 100.0,
        ];
    }

    /**
     * Pages with questions that are not finished yet.
     *
     * A question that has not been added to the attempt yet counts as unfinished;
     * a block without a usable question is ignored.
     *
     * @param \stdClass|null $attempt The attempt, null if the user has none.
     * @param \question_usage_by_activity|null $quba The usage of the attempt.
     * @param \stdClass[] $questionblocks All question blocks of the unit (with pageid).
     * @return int[] Page ids.
     */
    public function get_unfinished_pageids(?\stdClass $attempt, ?\question_usage_by_activity $quba, array $questionblocks): array {
        $layout = $attempt ? self::decode_layout($attempt->layout) : [];
        $references = new question_blocks($this->context);
        $pageids = [];
        foreach ($questionblocks as $block) {
            $slot = $layout[(int) $block->id] ?? null;
            if (!$slot && !$references->get_questionid((int) $block->id)) {
                // A block without a usable question never blocks the way.
                continue;
            }
            if (!$slot || !$quba || !$quba->get_question_state($slot)->is_finished()) {
                $pageids[(int) $block->pageid] = (int) $block->pageid;
            }
        }
        return array_values($pageids);
    }

    /**
     * Display options for questions in a learning unit.
     *
     * @return \question_display_options
     */
    public function get_display_options(): \question_display_options {
        $options = new \question_display_options();
        $options->context = $this->context;
        $options->marks = \question_display_options::MARK_AND_MAX;
        $options->markdp = 2;
        $options->correctness = \question_display_options::VISIBLE;
        $options->feedback = \question_display_options::VISIBLE;
        $options->numpartscorrect = \question_display_options::VISIBLE;
        $options->generalfeedback = \question_display_options::VISIBLE;
        $options->rightanswer = \question_display_options::HIDDEN;
        $options->manualcomment = \question_display_options::HIDDEN;
        $options->history = \question_display_options::HIDDEN;
        $options->flags = \question_display_options::HIDDEN;
        return $options;
    }

    /**
     * Delete the attempts and question usages of all users.
     */
    public function delete_all_attempts(): void {
        global $DB;
        \question_engine::delete_questions_usage_by_activities(new \qubaid_join(
            '{learningunit_attempt} la',
            'la.uniqueid',
            'la.learningunitid = :learningunitid',
            ['learningunitid' => $this->learningunit->id]
        ));
        $DB->delete_records('learningunit_attempt', ['learningunitid' => $this->learningunit->id]);
    }

    /**
     * Delete the attempt and question usage of one user.
     *
     * @param int $userid The user id.
     */
    public function delete_attempt(int $userid): void {
        global $DB;
        $attempt = $this->get_attempt($userid);
        if (!$attempt) {
            return;
        }
        \question_engine::delete_questions_usage_by_activity($attempt->uniqueid);
        $DB->delete_records('learningunit_attempt', ['id' => $attempt->id]);
    }

    /**
     * Decode the block id => slot map of an attempt.
     *
     * @param string|null $layout The stored layout.
     * @return int[]
     */
    public static function decode_layout(?string $layout): array {
        $decoded = json_decode((string) $layout, true);
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($decoded as $blockid => $slot) {
            $result[(int) $blockid] = (int) $slot;
        }
        return $result;
    }

    /**
     * Store achieved and available marks of the question blocks that still exist.
     *
     * @param \stdClass $attempt The attempt.
     * @param \question_usage_by_activity $quba The usage.
     */
    private function store_grades(\stdClass $attempt, \question_usage_by_activity $quba): void {
        global $DB;
        $manager = new content_manager($this->learningunit, $this->context);
        $existing = $manager->get_all_question_blocks();
        // Questions on pages that a page rule jumped over do not count.
        $skipped = navigation::for_user($this->learningunit, $this->context, (int) $attempt->userid, false, true)
            ->get_skipped_pageids();
        $sum = 0.0;
        $max = 0.0;
        foreach (self::decode_layout($attempt->layout) as $blockid => $slot) {
            if (!isset($existing[$blockid]) || in_array((int) $existing[$blockid]->pageid, $skipped, true)) {
                continue;
            }
            $max += (float) $quba->get_question_max_mark($slot);
            $sum += (float) ($quba->get_question_mark($slot) ?? 0);
        }
        $attempt->sumgrades = $sum;
        $attempt->maxgrades = $max;
        $attempt->timemodified = time();
        $DB->update_record('learningunit_attempt', (object) [
            'id' => $attempt->id,
            'layout' => $attempt->layout,
            'sumgrades' => $sum,
            'maxgrades' => $max,
            'timemodified' => $attempt->timemodified,
        ]);
    }
}
