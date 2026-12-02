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
 * Links question blocks to questions in the question bank of the learning unit.
 *
 * The questions live in the module context of the unit, so backup, restore
 * and export take them along. A block refers to a question bank entry through
 * question_references and always uses the latest ready version.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_blocks {
    /** @var string Component used in question_references. */
    public const COMPONENT = 'mod_learningunit';

    /** @var string Question area used in question_references. */
    public const AREA = 'block';

    /**
     * Create the helper.
     *
     * @param \context_module $context The module context of the unit.
     */
    public function __construct(
        /** @var \context_module The module context of the unit. */
        private readonly \context_module $context,
    ) {
    }

    /**
     * Questions of the unit's own question bank that can be used in a block.
     *
     * @return array Question bank entry id => "category: question name".
     */
    public function get_available_questions(): array {
        $options = [];
        foreach ($this->get_latest_questions() as $record) {
            $options[$record->id] = format_string($record->categoryname) . ': ' . format_string($record->name);
        }
        return $options;
    }

    /**
     * Latest ready versions of the questions in the unit's question bank.
     *
     * @return \stdClass[] Records with id (bank entry), questionid, name, categoryname, ordered by category and name.
     */
    public function get_latest_questions(): array {
        global $DB;
        $sql = "SELECT qbe.id, q.id AS questionid, q.name, qc.name AS categoryname
                  FROM {question_bank_entries} qbe
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                  JOIN {question_versions} qv ON qv.questionbankentryid = qbe.id
                  JOIN {question} q ON q.id = qv.questionid
                 WHERE qc.contextid = :contextid
                   AND q.parent = 0
                   AND q.qtype <> :random
                   AND qv.status = :ready
                   AND qv.version = (SELECT MAX(v.version)
                                       FROM {question_versions} v
                                      WHERE v.questionbankentryid = qbe.id
                                        AND v.status = :ready2)
              ORDER BY qc.name, q.name";
        return $DB->get_records_sql($sql, [
            'contextid' => $this->context->id,
            'random' => 'random',
            'ready' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'ready2' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
        ]);
    }

    /**
     * Link a block to a question bank entry of the unit.
     *
     * @param int $blockid The block id (already checked against the unit).
     * @param int $entryid The question bank entry id.
     * @throws \moodle_exception If the entry is not in the unit's question bank.
     */
    public function set_question(int $blockid, int $entryid): void {
        global $DB;
        if (!array_key_exists($entryid, $this->get_available_questions())) {
            throw new \moodle_exception('error:questionnotavailable', 'mod_learningunit');
        }
        $conditions = $this->reference_conditions($blockid);
        $existing = $DB->get_record('question_references', $conditions);
        if ($existing) {
            $DB->set_field('question_references', 'questionbankentryid', $entryid, ['id' => $existing->id]);
            return;
        }
        $DB->insert_record('question_references', (object) ($conditions + [
            'questionbankentryid' => $entryid,
            'version' => null,
        ]));
    }

    /**
     * The question bank entry a block refers to.
     *
     * @param int $blockid The block id.
     * @return int|null
     */
    public function get_entryid(int $blockid): ?int {
        global $DB;
        $entryid = $DB->get_field('question_references', 'questionbankentryid', $this->reference_conditions($blockid));
        return $entryid ? (int) $entryid : null;
    }

    /**
     * Id of the latest ready question version of a block, or null if there is none.
     *
     * @param int $blockid The block id.
     * @return int|null
     */
    public function get_questionid(int $blockid): ?int {
        global $DB;
        $entryid = $this->get_entryid($blockid);
        if (!$entryid) {
            return null;
        }
        $versions = $DB->get_records(
            'question_versions',
            [
                'questionbankentryid' => $entryid,
                'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            ],
            'version DESC',
            'questionid',
            0,
            1
        );
        $version = reset($versions);
        return $version ? (int) $version->questionid : null;
    }

    /**
     * Name of the question of a block for the editor overview.
     *
     * @param int $blockid The block id.
     * @return string Empty if the block has no question.
     */
    public function get_question_name(int $blockid): string {
        global $DB;
        $questionid = $this->get_questionid($blockid);
        if (!$questionid) {
            return '';
        }
        return format_string($DB->get_field('question', 'name', ['id' => $questionid]));
    }

    /**
     * Remove the link of a block, for example when the block is deleted.
     *
     * @param int $blockid The block id.
     */
    public function delete_reference(int $blockid): void {
        global $DB;
        $DB->delete_records('question_references', $this->reference_conditions($blockid));
    }

    /**
     * Remove all links of the unit.
     */
    public function delete_all_references(): void {
        global $DB;
        $DB->delete_records('question_references', [
            'usingcontextid' => $this->context->id,
            'component' => self::COMPONENT,
            'questionarea' => self::AREA,
        ]);
    }

    /**
     * Conditions identifying the reference of a block.
     *
     * @param int $blockid The block id.
     * @return array
     */
    private function reference_conditions(int $blockid): array {
        return [
            'usingcontextid' => $this->context->id,
            'component' => self::COMPONENT,
            'questionarea' => self::AREA,
            'itemid' => $blockid,
        ];
    }
}
