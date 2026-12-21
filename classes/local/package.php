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
 * Export and import of learning units as .lu.zip packages.
 *
 * A package contains:
 * - manifest.json: format, settings, pages with blocks and rules (pages referenced by key),
 * - files/<block key>/...: files of the blocks (pictures in text, image blocks),
 * - questions.xml: the questions of the question blocks as Moodle XML, in the order of
 *   the "question" numbers in the manifest.
 *
 * The import appends the pages to an existing unit; its questions go into a new category
 * of the unit's question bank.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class package {
    /** @var string Format name in the manifest. */
    public const FORMAT = 'mod_learningunit';

    /** @var int Version of the package format. */
    public const FORMAT_VERSION = 1;

    /** @var int Largest manifest that is read, in bytes. */
    private const MAX_MANIFEST = 5 * 1024 * 1024;

    /** @var int Most pages a package may contain. */
    private const MAX_PAGES = 500;

    /** @var int Most blocks a page may contain. */
    private const MAX_BLOCKS = 200;

    /**
     * Create the package of a unit.
     *
     * @param \stdClass $unit The learning unit.
     * @param \context_module $context The module context.
     * @param \stdClass $course The course.
     * @return string Path of the zip file in a request directory.
     */
    public static function export(\stdClass $unit, \context_module $context, \stdClass $course): string {
        $manager = new content_manager($unit, $context);
        $references = new question_blocks($context);
        $fs = get_file_storage();

        $pages = $manager->get_pages();
        $pagekeys = [];
        $number = 0;
        foreach ($pages as $page) {
            $pagekeys[(int) $page->id] = 'p' . (++$number);
        }

        $files = [];
        $questionids = [];
        $manifestpages = [];
        $blocknumber = 0;
        foreach ($pages as $page) {
            $manifestblocks = [];
            foreach ($manager->get_blocks((int) $page->id) as $block) {
                $blockkey = 'b' . (++$blocknumber);
                $entry = [
                    'key' => $blockkey,
                    'type' => $block->type,
                    'content' => (string) $block->content,
                    'contentformat' => (int) $block->contentformat,
                    'width' => block_layout::clean($block->width),
                ];
                if (block_types::has_question($block->type)) {
                    // A worksheet keeps its text; the question is created from it and exported as well.
                    if ($block->type === block_types::QUESTION) {
                        $entry['content'] = '';
                    }
                    $questionid = $references->get_questionid((int) $block->id);
                    if ($questionid) {
                        $questionids[] = $questionid;
                        $entry['question'] = count($questionids);
                    }
                }
                $areafiles = $fs->get_area_files(
                    $context->id,
                    'mod_learningunit',
                    content_manager::FILEAREA_BLOCK,
                    $block->id,
                    'filepath, filename',
                    false
                );
                $entry['files'] = [];
                foreach ($areafiles as $file) {
                    $path = 'files/' . $blockkey . $file->get_filepath() . $file->get_filename();
                    $files[$path] = $file;
                    $entry['files'][] = [
                        'path' => $path,
                        'filepath' => $file->get_filepath(),
                        'filename' => $file->get_filename(),
                        'author' => (string) $file->get_author(),
                        'license' => (string) $file->get_license(),
                    ];
                }
                $manifestblocks[] = $entry;
            }
            $manifestpage = [
                'key' => $pagekeys[(int) $page->id],
                'title' => $page->title,
                'blocks' => $manifestblocks,
            ];
            if (page_rules::has_rule($page)) {
                $manifestpage['rule'] = [
                    'source' => $pagekeys[(int) $page->rulesource] ?? null,
                    'threshold' => (int) $page->rulethreshold,
                    'pass' => self::target_key((int) $page->rulepass, $pagekeys),
                    'fail' => self::target_key((int) $page->rulefail, $pagekeys),
                ];
            }
            $manifestpages[] = $manifestpage;
        }

        $manifest = [
            'format' => self::FORMAT,
            'formatversion' => self::FORMAT_VERSION,
            'plugin' => get_config('mod_learningunit', 'version'),
            'exported' => time(),
            'name' => $unit->name,
            'settings' => [
                'navigation' => (int) $unit->navigation,
                'requireanswered' => (int) $unit->requireanswered,
            ],
            'pages' => $manifestpages,
        ];

        $dir = make_request_directory();
        $content = [
            'manifest.json' => [json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
        ];
        if ($questionids) {
            $content['questions.xml'] = [question_transfer::export_xml($questionids, $course)];
        }
        foreach ($files as $path => $file) {
            $content[$path] = $file;
        }
        $zipfile = $dir . '/package.zip';
        if (!get_file_packer('application/zip')->archive_to_pathname($content, $zipfile)) {
            throw new \moodle_exception('error:packageexport', 'mod_learningunit');
        }
        return $zipfile;
    }

    /**
     * Key of a rule target in the manifest.
     *
     * @param int $target Page id, page_rules::NEXT or page_rules::END.
     * @param array $pagekeys Page id => key.
     * @return string Page key, "next" or "end".
     */
    private static function target_key(int $target, array $pagekeys): string {
        if ($target === page_rules::END) {
            return 'end';
        }
        return $pagekeys[$target] ?? 'next';
    }

    /**
     * File name of the package for download.
     *
     * @param \stdClass $unit The learning unit.
     * @return string
     */
    public static function filename(\stdClass $unit): string {
        $name = clean_filename(\core_text::substr(trim(strip_tags($unit->name)), 0, 60));
        $name = trim((string) preg_replace('/\s+/u', '_', $name), '_');
        return ($name !== '' ? $name : 'learningunit') . '.lu.zip';
    }

    /**
     * Read and check the manifest of an extracted package.
     *
     * @param string $dir The directory with the extracted package.
     * @return array The manifest.
     * @throws \moodle_exception If the package is not a valid learning unit package.
     */
    public static function read_manifest(string $dir): array {
        $file = $dir . '/manifest.json';
        if (!is_file($file) || filesize($file) > self::MAX_MANIFEST) {
            throw new \moodle_exception('error:packageinvalid', 'mod_learningunit');
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        if (!is_array($manifest) || ($manifest['format'] ?? '') !== self::FORMAT) {
            throw new \moodle_exception('error:packageinvalid', 'mod_learningunit');
        }
        if ((int) ($manifest['formatversion'] ?? 0) > self::FORMAT_VERSION) {
            throw new \moodle_exception('error:packagenewer', 'mod_learningunit');
        }
        $pages = $manifest['pages'] ?? null;
        if (!is_array($pages) || count($pages) > self::MAX_PAGES) {
            throw new \moodle_exception('error:packageinvalid', 'mod_learningunit');
        }
        foreach ($pages as $page) {
            if (!is_array($page) || !is_array($page['blocks'] ?? null) || count($page['blocks']) > self::MAX_BLOCKS) {
                throw new \moodle_exception('error:packageinvalid', 'mod_learningunit');
            }
        }
        return $manifest;
    }

    /**
     * Import a package into a unit: pages are appended at the end.
     *
     * @param string $zipfile Path of the uploaded zip file.
     * @param \stdClass $unit The learning unit.
     * @param \context_module $context The module context.
     * @param \stdClass $course The course.
     * @param bool $applysettings Whether to take over navigation and "next page only after answering".
     * @return array ['pages' => int, 'blocks' => int, 'questions' => int]
     * @throws \moodle_exception If the package cannot be read.
     */
    public static function import(
        string $zipfile,
        \stdClass $unit,
        \context_module $context,
        \stdClass $course,
        bool $applysettings
    ): array {
        global $DB, $USER;
        $dir = make_request_directory();
        if (!get_file_packer('application/zip')->extract_to_pathname($zipfile, $dir)) {
            throw new \moodle_exception('error:packageinvalid', 'mod_learningunit');
        }
        $manifest = self::read_manifest($dir);
        $manager = new content_manager($unit, $context);
        $references = new question_blocks($context);
        $fs = get_file_storage();

        // Questions first, so blocks can be linked to them.
        $questionids = [];
        if (is_file($dir . '/questions.xml')) {
            require_capability('moodle/question:add', $context);
            $category = question_transfer::create_category(
                $context,
                get_string('importcategory', 'mod_learningunit', clean_param((string) ($manifest['name'] ?? ''), PARAM_TEXT))
            );
            $questionids = question_transfer::import_xml((string) file_get_contents($dir . '/questions.xml'), $category, $course);
        }

        $transaction = $DB->start_delegated_transaction();
        $pageids = [];
        $counts = ['pages' => 0, 'blocks' => 0, 'questions' => count($questionids)];
        foreach ($manifest['pages'] as $page) {
            $title = \core_text::substr(trim(clean_param((string) ($page['title'] ?? ''), PARAM_TEXT)), 0, 255);
            $pageid = $manager->add_page($title !== '' ? $title : get_string('untitledpage', 'mod_learningunit'));
            $pageids[(string) ($page['key'] ?? '')] = $pageid;
            $counts['pages']++;
            foreach ($page['blocks'] as $block) {
                $type = (string) ($block['type'] ?? '');
                if (!is_array($block) || !block_types::is_valid($type)) {
                    continue;
                }
                $blockid = $manager->add_block($pageid, $type);
                $counts['blocks']++;
                $manager->set_block_width($blockid, block_layout::clean($block['width'] ?? block_layout::FULL));
                foreach ((array) ($block['files'] ?? []) as $file) {
                    self::import_file($dir, (array) $file, $context, $blockid, (int) $USER->id, $fs);
                }
                if ($type === block_types::GRAPH) {
                    $content = graph::encode(graph::decode((string) ($block['content'] ?? '')));
                    $manager->update_block($blockid, $content, FORMAT_PLAIN);
                } else if ($type === block_types::TEXTENTRY) {
                    $content = textentry::encode(textentry::decode((string) ($block['content'] ?? '')));
                    $manager->update_block($blockid, $content, FORMAT_PLAIN);
                } else if ($type === block_types::FLASHCARDS) {
                    $deck = flashcards::decode((string) ($block['content'] ?? ''));
                    $manager->update_block($blockid, flashcards::encode($deck['cards'], $deck['shuffle']), FORMAT_PLAIN);
                } else if (block_types::is_media($type)) {
                    $settings = media_block::decode((string) ($block['content'] ?? ''));
                    $manager->update_block($blockid, media_block::encode($type, $settings), FORMAT_PLAIN);
                } else if (block_types::has_question($type)) {
                    if ($type === block_types::WORKSHEET) {
                        $manager->update_block($blockid, (string) ($block['content'] ?? ''), FORMAT_HTML);
                    }
                    $index = (int) ($block['question'] ?? 0);
                    if ($index > 0 && isset($questionids[$index - 1])) {
                        $entryid = (int) $DB->get_field(
                            'question_versions',
                            'questionbankentryid',
                            ['questionid' => $questionids[$index - 1]]
                        );
                        $references->set_question($blockid, $entryid);
                    }
                } else {
                    $format = (int) ($block['contentformat'] ?? FORMAT_HTML);
                    $format = in_array($format, [FORMAT_MOODLE, FORMAT_HTML, FORMAT_PLAIN, FORMAT_MARKDOWN], true)
                        ? $format : FORMAT_HTML;
                    $manager->update_block($blockid, (string) ($block['content'] ?? ''), $format);
                }
            }
        }

        // Rules point to pages of the package.
        foreach ($manifest['pages'] as $page) {
            $rule = $page['rule'] ?? null;
            $pageid = $pageids[(string) ($page['key'] ?? '')] ?? null;
            if (!is_array($rule) || !$pageid || !isset($pageids[(string) ($rule['source'] ?? '')])) {
                continue;
            }
            $target = static function ($key) use ($pageids): int {
                if ($key === 'end') {
                    return page_rules::END;
                }
                return $pageids[(string) $key] ?? page_rules::NEXT;
            };
            try {
                $manager->set_page_rule(
                    $pageid,
                    $pageids[(string) $rule['source']],
                    (int) ($rule['threshold'] ?? 0),
                    $target($rule['pass'] ?? 'next'),
                    $target($rule['fail'] ?? 'next')
                );
            } catch (\moodle_exception $e) {
                // An invalid rule of the package is left out; the editor shows the page without rule.
                continue;
            }
        }

        if ($applysettings && is_array($manifest['settings'] ?? null)) {
            $DB->update_record('learningunit', (object) [
                'id' => $unit->id,
                'navigation' => (int) ($manifest['settings']['navigation'] ?? 0) === navigation::FREE ? 1 : 0,
                'requireanswered' => empty($manifest['settings']['requireanswered']) ? 0 : 1,
                'timemodified' => time(),
            ]);
        }
        $transaction->allow_commit();
        return $counts;
    }

    /**
     * Copy one file of the package into the file area of a block.
     *
     * @param string $dir The directory with the extracted package.
     * @param array $file Description of the file in the manifest.
     * @param \context_module $context The module context.
     * @param int $blockid The new block id.
     * @param int $userid The importing user.
     * @param \file_storage $fs The file storage.
     */
    private static function import_file(
        string $dir,
        array $file,
        \context_module $context,
        int $blockid,
        int $userid,
        \file_storage $fs
    ): void {
        $path = (string) ($file['path'] ?? '');
        $filename = clean_param((string) ($file['filename'] ?? ''), PARAM_FILE);
        $filepath = clean_param((string) ($file['filepath'] ?? '/'), PARAM_PATH);
        if ($filepath === '' || $filepath[0] !== '/') {
            $filepath = '/' . $filepath;
        }
        if (substr($filepath, -1) !== '/') {
            $filepath .= '/';
        }
        // Only files inside the files/ folder of the package are read.
        if ($filename === '' || !preg_match('#^files/[A-Za-z0-9_-]+/#', $path) || str_contains($path, '..')) {
            return;
        }
        $source = realpath($dir . '/' . $path);
        $root = realpath($dir . '/files');
        if ($source === false || $root === false || !str_starts_with($source, $root . DIRECTORY_SEPARATOR) || !is_file($source)) {
            return;
        }
        if ($fs->file_exists($context->id, 'mod_learningunit', content_manager::FILEAREA_BLOCK, $blockid, $filepath, $filename)) {
            return;
        }
        $license = (string) preg_replace('/[^a-z0-9._-]/i', '', (string) ($file['license'] ?? ''));
        $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => $blockid,
            'filepath' => $filepath,
            'filename' => $filename,
            'userid' => $userid,
            'author' => \core_text::substr(clean_param((string) ($file['author'] ?? ''), PARAM_TEXT), 0, 255),
            'license' => $license !== '' ? $license : null,
        ], $source);
    }
}
