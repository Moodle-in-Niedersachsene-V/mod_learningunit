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

use mod_learningunit\local\block_types;
use mod_learningunit\local\content_manager;
use mod_learningunit\local\media_block;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for image and video blocks.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(media_block::class)]
final class media_block_test extends \advanced_testcase {
    /**
     * Only known settings are stored; text is cleaned and invalid links are dropped.
     */
    public function test_encode_cleans_settings(): void {
        $json = media_block::encode(block_types::IMAGE, [
            'alt' => ' A <b>leaf</b> ',
            'decorative' => '1',
            'caption' => 'Green',
            'attribution' => '',
            'evil' => 'x',
        ]);
        $this->assertSame(
            [
                'alt' => 'A leaf',
                'decorative' => 1,
                'caption' => 'Green',
                'attribution' => '',
                'licenseurl' => '',
                'sourceurl' => '',
                'aihash' => '',
            ],
            media_block::decode($json)
        );

        $video = media_block::decode(media_block::encode(block_types::VIDEO, [
            'url' => 'javascript:alert(1)',
            'title' => 'Film',
        ]));
        $this->assertSame('', $video['url']);
        $this->assertSame([], media_block::decode('not json'));
    }

    /**
     * Video links must be absolute http or https URLs.
     */
    public function test_is_allowed_url(): void {
        $this->assertTrue(media_block::is_allowed_url('https://tube.example.org/w/abc123'));
        $this->assertTrue(media_block::is_allowed_url('http://example.org/video.mp4'));
        $this->assertFalse(media_block::is_allowed_url('javascript:alert(1)'));
        $this->assertFalse(media_block::is_allowed_url('ftp://example.org/video.mp4'));
        $this->assertFalse(media_block::is_allowed_url('/local/path'));
        $this->assertFalse(media_block::is_allowed_url(''));
    }

    /**
     * Pictures of other servers are counted; pictures of the unit and of the site are not.
     */
    public function test_count_external_images(): void {
        $html = '<p><img src="https://example.org/a.png" alt="a">'
            . '<img alt="b" src=\'//cdn.example.net/b.jpg\'>'
            . '<img src="@@PLUGINFILE@@/c.png" alt="c">'
            . '<img src="https://moodle.example.com/pluginfile.php/1/d.png" alt="d">'
            . '<img src="//moodle.example.com/e.png" alt="e"></p>';
        $this->assertSame(2, media_block::count_external_images($html, 'https://moodle.example.com'));
        $this->assertSame(0, media_block::count_external_images('<p>No pictures</p>', 'https://moodle.example.com'));
    }

    /**
     * An image block shows its picture with alternative text, caption and licence.
     */
    public function test_render_image(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Pictures');
        $blockid = $manager->add_block($pageid, block_types::IMAGE);
        $settings = ['alt' => 'A green leaf', 'decorative' => 0, 'caption' => 'Leaf', 'attribution' => ''];
        $manager->update_block($blockid, media_block::encode(block_types::IMAGE, $settings), FORMAT_PLAIN);
        $block = $manager->get_block($blockid);

        $this->assertSame('', media_block::render_image($context, $block));
        $this->assertSame(['warning:imagemissing'], media_block::get_warnings($context, $block));

        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => $blockid,
            'filepath' => '/',
            'filename' => 'leaf.png',
            'userid' => $USER->id,
            'author' => 'Jane Doe',
            'license' => 'cc-4.0',
        ], 'png');

        $html = media_block::render_image($context, $block);
        $this->assertStringContainsString('alt="A green leaf"', $html);
        $this->assertStringContainsString('leaf.png', $html);
        $this->assertStringContainsString('Leaf', $html);
        $this->assertStringContainsString('Jane Doe', $html);
        $this->assertSame([], media_block::get_warnings($context, $block));
        $this->assertStringContainsString('leaf.png', media_block::preview($context, $block));
    }

    /**
     * A video block renders its link; a block without a valid link renders nothing.
     */
    public function test_render_video(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $manager = new content_manager($unit, $context);
        $pageid = $manager->add_page('Videos');
        $blockid = $manager->add_block($pageid, block_types::VIDEO);
        $settings = ['url' => 'https://tube.example.org/w/abc123', 'title' => 'Photosynthesis', 'caption' => ''];
        $manager->update_block($blockid, media_block::encode(block_types::VIDEO, $settings), FORMAT_PLAIN);

        $html = media_block::render_video($context, $manager->get_block($blockid));
        $this->assertStringContainsString('tube.example.org', $html);
        $this->assertStringContainsString('Photosynthesis', $html);
        $this->assertSame('Photosynthesis', media_block::preview($context, $manager->get_block($blockid)));

        $emptyid = $manager->add_block($pageid, block_types::VIDEO);
        $this->assertSame('', media_block::render_video($context, $manager->get_block($emptyid)));
        $this->assertSame(['warning:videomissing'], media_block::get_warnings($context, $manager->get_block($emptyid)));
    }

    /**
     * The title of a Commons file is read from the source of originals and thumbnails.
     */
    public function test_wikimedia_title_from_source(): void {
        $original = 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Green_leaf%C3%A4.jpg';
        $this->assertSame('File:Green_leafä.jpg', media_block::wikimedia_title_from_source($original));
        $this->assertSame(
            'File:Green_leafä.jpg',
            media_block::wikimedia_title_from_source(serialize((object) ['source' => $original]))
        );
        $thumb = 'https://upload.wikimedia.org/wikipedia/commons/thumb/c/cd/Leaf.svg/1200px-Leaf.svg.png';
        $this->assertSame('File:Leaf.svg', media_block::wikimedia_title_from_source($thumb));
        $this->assertNull(media_block::wikimedia_title_from_source('https://example.org/leaf.jpg'));
        $this->assertNull(media_block::wikimedia_title_from_source(null));
    }

    /**
     * Author, licence and links are taken from the Commons API answer; HTML is removed.
     */
    public function test_parse_wikimedia_metadata(): void {
        $metadata = media_block::parse_wikimedia_metadata($this->wikimedia_answer());
        $this->assertSame([
            'author' => 'Jane Doe',
            'license' => 'CC BY-SA 4.0',
            'licenseurl' => 'https://creativecommons.org/licenses/by-sa/4.0',
            'sourceurl' => 'https://commons.wikimedia.org/wiki/File:Leaf.jpg',
        ], $metadata);
        $this->assertNull(media_block::parse_wikimedia_metadata(['query' => ['pages' => []]]));
    }

    /**
     * A picture from Commons gets author, licence and links from the API.
     */
    public function test_fetch_wikimedia_attribution(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        ['mock' => $mock] = $this->get_mocked_http_client();
        $mock->append(new \GuzzleHttp\Psr7\Response(200, [], json_encode($this->wikimedia_answer())));

        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'Leaf.jpg',
            'userid' => $USER->id,
            'source' => serialize((object) ['source' => 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Leaf.jpg']),
        ], 'jpg');

        $result = media_block::fetch_wikimedia_attribution($file);
        $this->assertStringContainsString('Jane Doe', $result['attribution']);
        $this->assertStringContainsString('CC BY-SA 4.0', $result['attribution']);
        $this->assertSame('https://creativecommons.org/licenses/by-sa/4.0', $result['licenseurl']);
        $this->assertSame('https://commons.wikimedia.org/wiki/File:Leaf.jpg', $result['sourceurl']);
    }

    /**
     * Example answer of the Commons API.
     *
     * @return array
     */
    private function wikimedia_answer(): array {
        return [
            'query' => [
                'pages' => [
                    '-1' => [
                        'title' => 'File:Leaf.jpg',
                        'imageinfo' => [[
                            'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:Leaf.jpg',
                            'extmetadata' => [
                                'Artist' => ['value' => '<a href="//commons.wikimedia.org/wiki/User:Jane">Jane Doe</a>'],
                                'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                'LicenseUrl' => ['value' => 'https://creativecommons.org/licenses/by-sa/4.0'],
                            ],
                        ]],
                    ],
                ],
            ],
        ];
    }

    /**
     * The id of an image-pool picture is read from the direct link of the pool only.
     */
    public function test_imagepool_id_from_source(): void {
        $pool = 'https://bilddb.example.org';
        $id = '87607eb8bb56fc95d1ef6f30acde6c75';
        $link = $pool . '/datei/' . $id . '/voll/eule-mathematik-szenario.png';
        $this->assertSame($id, media_block::imagepool_id_from_source($link, $pool));
        $this->assertSame($id, media_block::imagepool_id_from_source(serialize((object) ['source' => $link]), $pool));
        $this->assertSame($id, media_block::imagepool_id_from_source($pool . '/datei.php?id=' . $id . '&g=voll', $pool));
        $this->assertNull(media_block::imagepool_id_from_source('https://other.example.org/datei/' . $id . '/voll/a.png', $pool));
        $this->assertNull(media_block::imagepool_id_from_source($link, ''));
        $this->assertNull(media_block::imagepool_id_from_source($pool . '/datei/xyz/voll/a.png', $pool));
    }

    /**
     * A picture from the image pool gets title, author and licence from the pool; the file is updated too.
     */
    public function test_fetch_imagepool_attribution(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('imagepoolurl', 'https://bilddb.example.org', 'mod_learningunit');
        ['mock' => $mock] = $this->get_mocked_http_client();
        $mock->append(new \GuzzleHttp\Psr7\Response(200, [], json_encode([
            'id' => '87607eb8bb56fc95d1ef6f30acde6c75',
            'titel' => 'Eule Mathematik Szenario',
            'urheber' => 'Moodle in Niedersachsen e. V.',
            'lizenz_name' => 'CC BY 4.0',
            'lizenz_url' => 'https://creativecommons.org/licenses/by/4.0/deed.de',
            'moodle_lizenz' => 'cc-4.0',
            'detail_url' => 'https://bilddb.example.org/bild.php?id=87607eb8bb56fc95d1ef6f30acde6c75',
            'quelle' => 'Bildpool',
        ])));

        $course = $this->getDataGenerator()->create_course();
        $unit = $this->getDataGenerator()->create_module('learningunit', ['course' => $course->id]);
        $context = \context_module::instance($unit->cmid);
        $link = 'https://bilddb.example.org/datei/87607eb8bb56fc95d1ef6f30acde6c75/voll/eule.png';
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'eule.png',
            'userid' => $USER->id,
            'author' => 'Admin User',
            'license' => 'unknown',
            'source' => serialize((object) ['source' => $link]),
        ], 'png');

        $result = media_block::fetch_external_attribution($file);
        $this->assertStringContainsString('Eule Mathematik Szenario', $result['attribution']);
        $this->assertStringContainsString('Moodle in Niedersachsen e. V.', $result['attribution']);
        $this->assertStringContainsString('CC BY 4.0', $result['attribution']);
        $this->assertSame('https://creativecommons.org/licenses/by/4.0/deed.de', $result['licenseurl']);
        $this->assertStringContainsString('bild.php', $result['sourceurl']);

        $file = get_file_storage()->get_file_by_id($file->get_id());
        $this->assertSame('cc-4.0', $file->get_license());
        $this->assertSame('Moodle in Niedersachsen e. V.', $file->get_author());
    }

    /**
     * Without a known licence the author of the file is not shown (it is often only the uploader).
     */
    public function test_no_attribution_without_licence(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_system::instance();
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_learningunit',
            'filearea' => content_manager::FILEAREA_BLOCK,
            'itemid' => 1,
            'filepath' => '/',
            'filename' => 'photo.png',
            'userid' => $USER->id,
            'author' => 'Admin User',
            'license' => 'unknown',
        ], 'png');
        $this->assertSame('', media_block::attribution_html($file, ''));
        $this->assertSame('Photo: Jane Doe', media_block::attribution_html($file, 'Photo: Jane Doe'));
    }
}
