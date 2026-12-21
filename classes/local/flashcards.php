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
 * Flashcards: cards with a front and a back side that learners turn over.
 *
 * The block stores the cards as JSON {cards: [{front, back}], shuffle}. Teachers enter one card per
 * line, front and back separated by a tab or a semicolon. Nothing is stored for learners: they go
 * through the cards, cards they did not know come again at the end of the round.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class flashcards {
    /** @var int Most cards in one block. */
    public const MAX_CARDS = 100;

    /** @var int Most characters of one side. */
    public const MAX_LENGTH = 300;

    /**
     * Reads the stored block content.
     *
     * @param string $content JSON of the block.
     * @return array{cards: array<int, array{front: string, back: string}>, shuffle: bool}
     */
    public static function decode(string $content): array {
        $data = json_decode($content, true);
        $cards = [];
        if (is_array($data) && is_array($data['cards'] ?? null)) {
            foreach ($data['cards'] as $card) {
                if (!is_array($card)) {
                    continue;
                }
                $front = self::clean_side((string) ($card['front'] ?? ''));
                $back = self::clean_side((string) ($card['back'] ?? ''));
                if ($front !== '' && $back !== '') {
                    $cards[] = ['front' => $front, 'back' => $back];
                }
            }
        }
        return [
            'cards' => array_slice($cards, 0, self::MAX_CARDS),
            'shuffle' => is_array($data) ? !empty($data['shuffle']) : true,
        ];
    }

    /**
     * Content to store.
     *
     * @param array $cards Cards with front and back.
     * @param bool $shuffle Whether the cards are shuffled for each round.
     * @return string JSON
     */
    public static function encode(array $cards, bool $shuffle): string {
        $decoded = self::decode((string) json_encode(['cards' => array_values($cards), 'shuffle' => $shuffle]));
        return (string) json_encode($decoded, JSON_UNESCAPED_UNICODE);
    }

    /**
     * One side of a card: plain text in one line.
     *
     * @param string $text Text.
     * @return string
     */
    private static function clean_side(string $text): string {
        $text = clean_param($text, PARAM_TEXT);
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        return \core_text::substr($text, 0, self::MAX_LENGTH);
    }

    /**
     * Reads the list of the form: one card per line, front and back separated by a tab or a semicolon.
     *
     * @param string $list Text of the form.
     * @return array{cards: array<int, array{front: string, back: string}>, errors: string[]}
     */
    public static function parse_list(string $list): array {
        $cards = [];
        $errors = [];
        $lines = preg_split('/\R/u', $list);
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $separator = str_contains($line, "\t") ? "\t" : ';';
            $parts = explode($separator, $line, 2);
            $front = self::clean_side($parts[0]);
            $back = self::clean_side($parts[1] ?? '');
            $number = $index + 1;
            if ($front === '' || $back === '') {
                $errors[] = get_string('flashcards:invalidline', 'mod_learningunit', $number);
                continue;
            }
            if (\core_text::strlen(trim($parts[0])) > self::MAX_LENGTH || \core_text::strlen(trim($parts[1])) > self::MAX_LENGTH) {
                $errors[] = get_string('flashcards:toolong', 'mod_learningunit', ['line' => $number, 'max' => self::MAX_LENGTH]);
                continue;
            }
            $cards[] = ['front' => $front, 'back' => $back];
        }
        if (!$cards && !$errors) {
            $errors[] = get_string('flashcards:nocards', 'mod_learningunit');
        }
        if (count($cards) > self::MAX_CARDS) {
            $errors[] = get_string('flashcards:toomany', 'mod_learningunit', self::MAX_CARDS);
        }
        return ['cards' => $cards, 'errors' => $errors];
    }

    /**
     * Text of the form for stored cards.
     *
     * @param array $cards Cards with front and back.
     * @return string One card per line.
     */
    public static function format_list(array $cards): string {
        $lines = [];
        foreach ($cards as $card) {
            $separator = str_contains($card['front'] . $card['back'], ';') ? "\t" : ' ; ';
            $lines[] = $card['front'] . $separator . $card['back'];
        }
        return implode("\n", $lines);
    }

    /**
     * Short preview for the editor overview.
     *
     * @param string $content Stored content.
     * @return string Plain text.
     */
    public static function preview(string $content): string {
        $cards = self::decode($content)['cards'];
        $fronts = array_column(array_slice($cards, 0, 6), 'front');
        return get_string('flashcards:count', 'mod_learningunit', count($cards))
            . ($fronts ? ' – ' . implode(' · ', $fronts) : '');
    }

    /**
     * HTML of the cards. Without JavaScript they are a list to unfold; flashcards.js turns them into a deck.
     *
     * @param string $content Stored content.
     * @param callable $format Turns the plain text of a side into HTML.
     * @return string HTML
     */
    public static function render(string $content, callable $format): string {
        $data = self::decode($content);
        if (!$data['cards']) {
            return '';
        }
        $items = '';
        $printitems = '';
        foreach ($data['cards'] as $card) {
            $printitems .= \html_writer::tag('li', $format($card['front']) . ' – ' . $format($card['back']));
            $items .= \html_writer::tag(
                'li',
                \html_writer::tag(
                    'details',
                    \html_writer::tag('summary', $format($card['front']), ['class' => 'lu-fc-front'])
                        . \html_writer::div($format($card['back']), 'lu-fc-back')
                ),
                ['class' => 'lu-fc-item']
            );
        }
        $placeholders = ['number' => '{number}', 'count' => '{count}', 'known' => '{known}', 'first' => '{first}'];
        $strings = [];
        foreach (['flip', 'known', 'again', 'front', 'back', 'progress', 'done', 'restart', 'hard', 'hint'] as $key) {
            $strings[$key] = get_string('flashcards:' . $key, 'mod_learningunit', (object) $placeholders);
        }
        // All cards for printing; the deck itself shows one card at a time.
        return \html_writer::div(
            \html_writer::tag('ol', $items, ['class' => 'lu-fc-list']),
            'lu-flashcards',
            [
                'data-shuffle' => $data['shuffle'] ? '1' : '0',
                'data-strings' => json_encode($strings, JSON_UNESCAPED_UNICODE),
            ]
        ) . \html_writer::tag('ol', $printitems, ['class' => 'lu-fc-printlist']);
    }

    /**
     * Side of a card in Moodle: plain text, with the filters of the course (for example formulas).
     *
     * @param \context $context Context.
     * @return callable
     */
    public static function moodle_formatter(\context $context): callable {
        return function (string $text) use ($context): string {
            return format_text(s($text), FORMAT_HTML, ['context' => $context, 'para' => false]);
        };
    }
}
