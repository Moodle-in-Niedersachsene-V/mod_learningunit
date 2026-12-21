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
 * Free text block: learners write a text, the teacher reads it and gives feedback.
 *
 * The settings of the block are stored as JSON in the block content. Texts and feedback
 * are plain text: they are never interpreted as HTML and always printed with s().
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class textentry {
    /** @var string Table of the texts. */
    public const TABLE = 'learningunit_text';

    /** @var int Upper limit of characters of a text. */
    public const MAX_CHARS = 20000;

    /** @var int Upper limit of characters of the task and of the feedback. */
    public const MAX_TASK = 3000;

    /** @var int Upper limit of characters of the placeholder. */
    public const MAX_PLACEHOLDER = 200;

    /** @var int Smallest number of rows. */
    public const MIN_ROWS = 2;

    /** @var int Largest number of rows. */
    public const MAX_ROWS = 30;

    /** @var int Default number of rows. */
    public const DEFAULT_ROWS = 8;

    /**
     * Settings of a block, cleaned.
     *
     * @param string $content JSON content of the block.
     * @return array task, placeholder, rows, maxchars
     */
    public static function decode(string $content): array {
        $data = json_decode($content, true);
        return self::clean_settings(is_array($data) ? $data : []);
    }

    /**
     * JSON content of a block.
     *
     * @param array $settings Settings.
     * @return string
     */
    public static function encode(array $settings): string {
        return json_encode(self::clean_settings($settings), JSON_UNESCAPED_UNICODE);
    }

    /**
     * Clean settings, for example from a package.
     *
     * @param array $settings Raw settings.
     * @return array task, placeholder, rows, maxchars
     */
    public static function clean_settings(array $settings): array {
        $rows = (int) ($settings['rows'] ?? self::DEFAULT_ROWS);
        $maxchars = (int) ($settings['maxchars'] ?? 0);
        return [
            'task' => self::clean_text((string) ($settings['task'] ?? ''), self::MAX_TASK),
            'placeholder' => self::clean_line((string) ($settings['placeholder'] ?? ''), self::MAX_PLACEHOLDER),
            'rows' => min(self::MAX_ROWS, max(self::MIN_ROWS, $rows)),
            'maxchars' => $maxchars > 0 ? min(self::MAX_CHARS, $maxchars) : 0,
        ];
    }

    /**
     * Characters a learner may write in a block.
     *
     * @param array $settings Settings of the block.
     * @return int
     */
    public static function limit(array $settings): int {
        return $settings['maxchars'] > 0 ? (int) $settings['maxchars'] : self::MAX_CHARS;
    }

    /**
     * Plain text with unified line breaks, without control characters, shortened to a limit.
     *
     * @param string $text The text.
     * @param int $limit Most characters.
     * @return string
     */
    public static function clean_text(string $text, int $limit): string {
        $text = clean_param($text, PARAM_NOTAGS);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Control characters other than tab and line break have no place in a text.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
        $text = rtrim($text);
        if (\core_text::strlen($text) > $limit) {
            $text = \core_text::substr($text, 0, $limit);
        }
        return $text;
    }

    /**
     * One line of plain text.
     *
     * @param string $text The text.
     * @param int $limit Most characters.
     * @return string
     */
    private static function clean_line(string $text, int $limit): string {
        return trim(preg_replace('/\s+/u', ' ', self::clean_text($text, $limit)) ?? '');
    }

    /**
     * Number of words of a text.
     *
     * @param string $text The text.
     * @return int
     */
    public static function count_words(string $text): int {
        $text = trim($text);
        if ($text === '') {
            return 0;
        }
        return count(preg_split('/\s+/u', $text) ?: []);
    }

    /**
     * Plain text as HTML: escaped, with line breaks.
     *
     * @param string $text The text.
     * @return string HTML
     */
    public static function text_html(string $text): string {
        return nl2br(s($text), false);
    }

    /**
     * Short text for the overview of the editor.
     *
     * @param string $content JSON content of the block.
     * @return string Plain text.
     */
    public static function preview(string $content): string {
        $settings = self::decode($content);
        $size = get_string('textentry:previewsize', 'mod_learningunit', $settings['rows']);
        return $settings['task'] === '' ? $size : $size . ' – ' . $settings['task'];
    }

    /**
     * The text of a learner in a block.
     *
     * @param int $blockid Block id.
     * @param int $userid User id.
     * @return \stdClass|null
     */
    public static function get_text(int $blockid, int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['blockid' => $blockid, 'userid' => $userid]) ?: null;
    }

    /**
     * Texts of a block, by user id.
     *
     * @param int $blockid Block id.
     * @return \stdClass[]
     */
    public static function get_texts(int $blockid): array {
        global $DB;
        $records = $DB->get_records(self::TABLE, ['blockid' => $blockid]);
        $texts = [];
        foreach ($records as $record) {
            $texts[(int) $record->userid] = $record;
        }
        return $texts;
    }

    /**
     * Save the text of a learner. An empty text without feedback removes the record.
     *
     * @param \stdClass $block The block, of type textentry.
     * @param int $unitid Id of the learning unit.
     * @param int $userid User id.
     * @param string $text The text.
     * @return \stdClass|null The saved record, null if removed.
     */
    public static function save_text(\stdClass $block, int $unitid, int $userid, string $text): ?\stdClass {
        global $DB;
        if ($block->type !== block_types::TEXTENTRY) {
            throw new \coding_exception('The block is not a free text block.');
        }
        $text = self::clean_text($text, self::limit(self::decode((string) $block->content)));
        $record = self::get_text((int) $block->id, $userid);
        $now = time();
        if ($record) {
            if ($text === '' && trim((string) $record->feedback) === '') {
                $DB->delete_records(self::TABLE, ['id' => $record->id]);
                return null;
            }
            $DB->update_record(self::TABLE, (object) ['id' => $record->id, 'text' => $text, 'timemodified' => $now]);
            $record->text = $text;
            $record->timemodified = $now;
            return $record;
        }
        if ($text === '') {
            return null;
        }
        $record = (object) [
            'learningunitid' => $unitid,
            'blockid' => (int) $block->id,
            'userid' => $userid,
            'text' => $text,
            'feedback' => '',
            'feedbackby' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
            'timefeedback' => 0,
        ];
        $record->id = $DB->insert_record(self::TABLE, $record);
        return $record;
    }

    /**
     * Save the feedback of a teacher.
     *
     * @param \stdClass $record The text record.
     * @param string $feedback The feedback, plain text.
     * @param int $teacherid User id of the teacher.
     * @return \stdClass The record.
     */
    public static function save_feedback(\stdClass $record, string $feedback, int $teacherid): \stdClass {
        global $DB;
        $feedback = self::clean_text($feedback, self::MAX_TASK);
        // Only the feedback fields: the text may have changed since the record was read.
        $update = (object) [
            'id' => $record->id,
            'feedback' => $feedback,
            'feedbackby' => $feedback === '' ? 0 : $teacherid,
            'timefeedback' => $feedback === '' ? 0 : time(),
        ];
        $DB->update_record(self::TABLE, $update);
        $record->feedback = $update->feedback;
        $record->feedbackby = $update->feedbackby;
        $record->timefeedback = $update->timefeedback;
        return $record;
    }

    /**
     * Delete the texts of a block.
     *
     * @param int $blockid Block id.
     */
    public static function delete_for_block(int $blockid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['blockid' => $blockid]);
    }

    /**
     * Delete the texts of a learning unit, optionally of one user.
     *
     * @param int $unitid Id of the learning unit.
     * @param int $userid User id, 0 for all.
     */
    public static function delete_for_unit(int $unitid, int $userid = 0): void {
        global $DB;
        $params = ['learningunitid' => $unitid] + ($userid ? ['userid' => $userid] : []);
        $DB->delete_records(self::TABLE, $params);
    }

    /**
     * Element id of the text field of a block.
     *
     * @param int $blockid Block id.
     * @return string
     */
    public static function field_id(int $blockid): string {
        return 'mod-learningunit-text-' . $blockid;
    }

    /**
     * Element id of the form that saves the text of a block.
     *
     * The form stands outside the response form of the questions; the field refers to it with the form attribute.
     *
     * @param int $blockid Block id.
     * @return string
     */
    public static function form_id(int $blockid): string {
        return 'mod-learningunit-textform-' . $blockid;
    }

    /**
     * The task text as HTML.
     *
     * @param array $settings Settings.
     * @return string HTML
     */
    private static function task_html(array $settings): string {
        if ($settings['task'] === '') {
            return '';
        }
        return \html_writer::div(self::text_html($settings['task']), 'mod-learningunit-textentry-task mb-2');
    }

    /**
     * The block in the learner view of Moodle.
     *
     * @param \stdClass $block The block.
     * @param \stdClass|null $record Saved text of the learner.
     * @param bool $canwrite Whether the learner may write.
     * @param int $cmid Course module id.
     * @return string HTML
     */
    public static function render(\stdClass $block, ?\stdClass $record, bool $canwrite, int $cmid): string {
        $settings = self::decode((string) $block->content);
        $blockid = (int) $block->id;
        $html = self::task_html($settings);
        if (!$canwrite) {
            return $html . \html_writer::div(get_string('textentry:cannotwrite', 'mod_learningunit'), 'alert alert-secondary');
        }
        $text = $record ? (string) $record->text : '';
        $limit = self::limit($settings);
        $fieldid = self::field_id($blockid);
        $formid = self::form_id($blockid);

        $html .= \html_writer::label(get_string('textentry:yourtext', 'mod_learningunit'), $fieldid, false, [
            'class' => 'form-label d-print-none',
        ]);
        $attributes = [
            'id' => $fieldid,
            'name' => 'text',
            'form' => $formid,
            'rows' => $settings['rows'],
            'maxlength' => $limit,
            'class' => 'form-control mod-learningunit-textentry-field d-print-none',
            'spellcheck' => 'true',
        ];
        if ($settings['placeholder'] !== '') {
            $attributes['placeholder'] = $settings['placeholder'];
        }
        $html .= \html_writer::tag('textarea', s($text), $attributes);
        // Printed instead of the field: a field would cut long texts.
        $html .= \html_writer::div(s($text), 'mod-learningunit-textentry-printtext d-none d-print-block');

        foreach (['sesskey' => sesskey(), 'id' => $cmid, 'blockid' => $blockid] as $name => $value) {
            $html .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value, 'form' => $formid]);
        }
        $saved = $record ? get_string('textentry:savedat', 'mod_learningunit', userdate($record->timemodified)) : '';
        $html .= \html_writer::div(
            \html_writer::tag('button', get_string('textentry:save', 'mod_learningunit'), [
                'type' => 'submit',
                'form' => $formid,
                'class' => 'btn btn-secondary btn-sm',
            ])
            . \html_writer::span($saved, 'mod-learningunit-textentry-status small text-muted', ['aria-live' => 'polite'])
            . \html_writer::span('', 'mod-learningunit-textentry-counter small text-muted ms-auto'),
            'd-flex flex-wrap align-items-center gap-2 mt-2 d-print-none'
        );

        if ($record && trim((string) $record->feedback) !== '') {
            $html .= \html_writer::div(
                \html_writer::tag('strong', get_string('textentry:feedback', 'mod_learningunit')) . '<br>'
                    . self::text_html((string) $record->feedback),
                'alert alert-info mt-3 mb-0 mod-learningunit-textentry-feedback'
            );
        }

        $strings = [
            'counter' => get_string('textentry:counter', 'mod_learningunit', (object) ['words' => '{words}',
                'chars' => '{chars}', 'max' => '{max}']),
            'saving' => get_string('textentry:saving', 'mod_learningunit'),
            'saved' => get_string('textentry:savednow', 'mod_learningunit'),
            'failed' => get_string('textentry:savefailed', 'mod_learningunit'),
            'unsaved' => get_string('textentry:unsaved', 'mod_learningunit'),
        ];
        return \html_writer::div($html, 'mod-learningunit-textentry', [
            'data-formid' => $formid,
            'data-max' => $limit,
            'data-strings' => json_encode($strings, JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * The block in a SCORM package: the text is kept by the player.
     *
     * @param string $content JSON content of the block.
     * @param string $blockkey Key of the block in the package.
     * @return string HTML
     */
    public static function render_scorm(string $content, string $blockkey): string {
        $settings = self::decode($content);
        $fieldid = 'lu-text-' . $blockkey;
        $attributes = [
            'id' => $fieldid,
            'rows' => $settings['rows'],
            'maxlength' => self::limit($settings),
            'class' => 'lu-textfield',
            'spellcheck' => 'true',
        ];
        if ($settings['placeholder'] !== '') {
            $attributes['placeholder'] = $settings['placeholder'];
        }
        $task = $settings['task'] === '' ? '' : \html_writer::div(self::text_html($settings['task']), 'lu-texttask');
        return \html_writer::div(
            $task
            . \html_writer::label(
                get_string('textentry:yourtext', 'mod_learningunit'),
                $fieldid,
                false,
                ['class' => 'lu-textlabel']
            )
            . \html_writer::tag('textarea', '', $attributes)
            . \html_writer::div('', 'lu-printtext')
            . \html_writer::div('', 'lu-textstatus', ['aria-live' => 'polite']),
            'lu-textentry',
            ['data-key' => $blockkey]
        );
    }

    /**
     * The block on paper: task and lines to write on.
     *
     * @param string $content JSON content of the block.
     * @return string HTML
     */
    public static function print_html(string $content): string {
        $settings = self::decode($content);
        $lines = str_repeat(\html_writer::div('', 'mod-learningunit-print-line'), $settings['rows']);
        return self::task_html($settings) . \html_writer::div($lines, 'mod-learningunit-print-answer');
    }
}
