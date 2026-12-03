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
 * Settings and output of image and video blocks.
 *
 * The settings are stored as JSON in the content field of the block. The picture
 * of an image block is stored in the file area "block" with the block id as item id.
 * A video block stores a link; the media filters of the site or the PeerTube
 * repository turn the link into a player.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class media_block {
    /** @var string[] Settings kept for image blocks. */
    private const IMAGE_KEYS = ['alt', 'decorative', 'caption', 'attribution', 'licenseurl', 'sourceurl', 'aihash'];

    /** @var string[] Settings that hold links. */
    private const URL_KEYS = ['url', 'licenseurl', 'sourceurl'];

    /** @var string Host of the original files of Wikimedia Commons. */
    private const WIKIMEDIA_UPLOAD_HOST = 'upload.wikimedia.org';

    /** @var string API of Wikimedia Commons for file information. */
    private const WIKIMEDIA_API = 'https://commons.wikimedia.org/w/api.php';

    /** @var string[] Settings kept for video blocks. */
    private const VIDEO_KEYS = ['url', 'title', 'caption'];

    /**
     * File manager options for the picture of an image block.
     *
     * @return array
     */
    public static function image_file_options(): array {
        global $CFG;
        return [
            'subdirs' => 0,
            'maxfiles' => 1,
            'maxbytes' => $CFG->maxbytes,
            'accepted_types' => ['web_image'],
        ];
    }

    /**
     * Read the settings of a media block.
     *
     * @param string|null $content The stored content.
     * @return array
     */
    public static function decode(?string $content): array {
        $decoded = json_decode((string) $content, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Build the stored content of a media block; unknown keys are dropped and values cleaned.
     *
     * @param string $type The block type (image or video).
     * @param array $settings The settings.
     * @return string JSON
     */
    public static function encode(string $type, array $settings): string {
        $keys = $type === block_types::IMAGE ? self::IMAGE_KEYS : self::VIDEO_KEYS;
        $clean = [];
        foreach ($keys as $key) {
            $value = $settings[$key] ?? '';
            if ($key === 'decorative') {
                $clean[$key] = !empty($value) ? 1 : 0;
            } else if ($key === 'aihash') {
                // Content hash of a picture created with AI.
                $clean[$key] = preg_match('~^[0-9a-f]{40}$~', (string) $value) ? (string) $value : '';
            } else if (in_array($key, self::URL_KEYS, true)) {
                $clean[$key] = self::is_allowed_url((string) $value) ? (string) $value : '';
            } else {
                $clean[$key] = trim(clean_param((string) $value, PARAM_TEXT));
            }
        }
        return json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Whether a video link may be stored: an absolute http or https URL.
     *
     * @param string $url The URL.
     * @return bool
     */
    public static function is_allowed_url(string $url): bool {
        $url = trim($url);
        if ($url === '' || clean_param($url, PARAM_URL) !== $url) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);
        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    /**
     * The picture of an image block.
     *
     * @param \context_module $context The module context.
     * @param int $blockid The block id.
     * @return \stored_file|null
     */
    public static function get_image_file(\context_module $context, int $blockid): ?\stored_file {
        $files = get_file_storage()->get_area_files(
            $context->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $blockid,
            'id',
            false
        );
        return $files ? reset($files) : null;
    }

    /**
     * Licence information of a picture, or null when the licence is unknown.
     *
     * @param \stored_file $file The picture.
     * @return \stdClass|null Object with fullname and source.
     */
    public static function get_license(\stored_file $file): ?\stdClass {
        global $CFG;
        require_once($CFG->libdir . '/licenselib.php');
        $shortname = (string) $file->get_license();
        if ($shortname === '' || $shortname === 'unknown') {
            return null;
        }
        $license = \license_manager::get_license_by_shortname($shortname);
        return $license ?: null;
    }

    /**
     * Whether the picture of an image block was created with AI.
     *
     * The label belongs to the picture: settings store the content hash of the
     * AI picture, and the label disappears when the picture is replaced.
     *
     * @param \stored_file $file The picture.
     * @param array $settings The settings of the block.
     * @return bool
     */
    public static function is_ai_generated(\stored_file $file, array $settings): bool {
        $hash = (string) ($settings['aihash'] ?? '');
        return $hash !== '' && $hash === $file->get_contenthash();
    }

    /**
     * Label "KI-generiert" for a picture created with AI.
     *
     * @param string $class CSS class of the label.
     * @return string HTML
     */
    public static function ai_label(string $class): string {
        return \html_writer::span(get_string('ai:generated', 'mod_learningunit'), $class);
    }

    /**
     * HTML of an image block for learners.
     *
     * @param \context_module $context The module context.
     * @param \stdClass $block The block.
     * @return string Empty if the picture is missing.
     */
    public static function render_image(\context_module $context, \stdClass $block): string {
        $file = self::get_image_file($context, (int) $block->id);
        if (!$file) {
            return '';
        }
        $settings = self::decode($block->content);
        $url = \moodle_url::make_pluginfile_url(
            $context->id,
            'mod_learningunit',
            content_manager::FILEAREA_BLOCK,
            $block->id,
            $file->get_filepath(),
            $file->get_filename()
        );
        $alt = !empty($settings['decorative']) ? '' : (string) ($settings['alt'] ?? '');
        $html = \html_writer::empty_tag('img', [
            'src' => $url->out(false),
            'alt' => $alt,
            'class' => 'img-fluid figure-img rounded',
        ]);

        $caption = '';
        if (self::is_ai_generated($file, $settings)) {
            $caption .= \html_writer::div(self::ai_label('badge bg-info text-dark mod-learningunit-ailabel'));
        }
        if (($settings['caption'] ?? '') !== '') {
            $caption .= \html_writer::div(s($settings['caption']));
        }
        $attribution = self::attribution_html($file, (string) ($settings['attribution'] ?? ''), $settings);
        if ($attribution !== '') {
            $caption .= \html_writer::div($attribution, 'small');
        }
        if ($caption !== '') {
            $html .= \html_writer::tag('figcaption', $caption, ['class' => 'figure-caption']);
        }
        return \html_writer::tag('figure', $html, ['class' => 'figure mod-learningunit-figure d-block']);
    }

    /**
     * Source and licence line of a picture.
     *
     * A text entered by the teacher wins; otherwise author and licence of the file are used.
     *
     * @param \stored_file $file The picture.
     * @param string $custom Attribution entered by the teacher or taken from Wikimedia Commons.
     * @param array $links Optional links to the licence (licenseurl) and the source page (sourceurl).
     * @return string HTML, empty if nothing is known.
     */
    public static function attribution_html(\stored_file $file, string $custom, array $links = []): string {
        if (trim($custom) !== '') {
            $html = s($custom);
            foreach (['licenseurl' => 'licencelink', 'sourceurl' => 'sourcelink'] as $key => $stringkey) {
                $url = (string) ($links[$key] ?? '');
                if (self::is_allowed_url($url)) {
                    $html .= ' (' . \html_writer::link(
                        $url,
                        get_string($stringkey, 'mod_learningunit'),
                        ['target' => '_blank', 'rel' => 'noopener']
                    ) . ')';
                }
            }
            return $html;
        }
        $license = self::get_license($file);
        if (!$license) {
            // Without a licence the author is often just the person who uploaded the file: show nothing.
            return '';
        }
        $author = trim((string) $file->get_author());
        $licensehtml = '';
        if ($license) {
            $licensehtml = s($license->fullname);
            if (!empty($license->source)) {
                $licensehtml = \html_writer::link($license->source, $licensehtml, ['target' => '_blank', 'rel' => 'noopener']);
            }
        }
        if ($author !== '' && $licensehtml !== '') {
            return get_string('attributionauthorlicense', 'mod_learningunit', ['author' => s($author), 'license' => $licensehtml]);
        }
        if ($author !== '') {
            return get_string('attributionauthor', 'mod_learningunit', s($author));
        }
        return get_string('attributionlicense', 'mod_learningunit', $licensehtml);
    }

    /**
     * HTML of a video block for learners.
     *
     * The link goes through format_text(), so the media filters of the site can embed it.
     * The PeerTube repository replaces links to its instance with a player.
     *
     * @param \context_module $context The module context.
     * @param \stdClass $block The block.
     * @return string Empty if no valid link is stored.
     */
    public static function render_video(\context_module $context, \stdClass $block): string {
        $settings = self::decode($block->content);
        $url = (string) ($settings['url'] ?? '');
        if (!self::is_allowed_url($url)) {
            return '';
        }
        $title = (string) ($settings['title'] ?? '');
        $link = \html_writer::tag('p', \html_writer::link($url, s($title !== '' ? $title : $url)));
        $html = format_text($link, FORMAT_HTML, ['context' => $context]);
        if (($settings['caption'] ?? '') !== '') {
            $html .= \html_writer::div(s($settings['caption']), 'small text-muted');
        }
        return $html;
    }

    /**
     * Short description of a media block for the editor overview.
     *
     * @param \context_module $context The module context.
     * @param \stdClass $block The block.
     * @return string Plain text.
     */
    public static function preview(\context_module $context, \stdClass $block): string {
        $settings = self::decode($block->content);
        if ($block->type === block_types::VIDEO) {
            $title = (string) ($settings['title'] ?? '');
            return $title !== '' ? $title : (string) ($settings['url'] ?? '');
        }
        $file = self::get_image_file($context, (int) $block->id);
        $name = $file ? $file->get_filename() : '';
        $alt = (string) ($settings['alt'] ?? '');
        $isai = $file && self::is_ai_generated($file, $settings);
        $label = $isai ? ' (' . get_string('ai:generated', 'mod_learningunit') . ')' : '';
        return trim($name . $label . ($alt !== '' ? ' – ' . $alt : ''));
    }

    /**
     * Hints for the editor overview: missing picture, missing licence, missing link.
     *
     * @param \context_module $context The module context.
     * @param \stdClass $block The block.
     * @return string[] Language string keys.
     */
    public static function get_warnings(\context_module $context, \stdClass $block): array {
        if ($block->type === block_types::VIDEO) {
            $settings = self::decode($block->content);
            return self::is_allowed_url((string) ($settings['url'] ?? '')) ? [] : ['warning:videomissing'];
        }
        if ($block->type !== block_types::IMAGE) {
            return [];
        }
        $file = self::get_image_file($context, (int) $block->id);
        if (!$file) {
            return ['warning:imagemissing'];
        }
        $settings = self::decode($block->content);
        if (!self::get_license($file) && trim((string) ($settings['attribution'] ?? '')) === '') {
            return ['warning:licensemissing'];
        }
        return [];
    }

    /**
     * Title of a Wikimedia Commons file ("File:Name.jpg") from the source field of a stored file.
     *
     * The Wikimedia repository stores the address of the original file on upload.wikimedia.org.
     *
     * @param string|null $source The source field of the file.
     * @return string|null Null if the file does not come from Wikimedia Commons.
     */
    public static function wikimedia_title_from_source(?string $source): ?string {
        $source = self::source_url($source);
        if (strtolower((string) parse_url($source, PHP_URL_HOST)) !== self::WIKIMEDIA_UPLOAD_HOST) {
            return null;
        }
        $segments = array_values(array_filter(explode('/', (string) parse_url($source, PHP_URL_PATH)), 'strlen'));
        $thumb = array_search('thumb', $segments, true);
        if ($thumb !== false) {
            // Thumbnails: /wikipedia/commons/thumb/a/ab/Name.svg/1200px-Name.svg.png.
            $name = $segments[$thumb + 3] ?? '';
        } else {
            $name = (string) end($segments);
        }
        $name = trim(rawurldecode($name));
        return $name === '' ? null : 'File:' . $name;
    }

    /**
     * Author, licence and links from an answer of the Wikimedia Commons API (prop=imageinfo, iiprop=extmetadata|url).
     *
     * @param array $response The decoded JSON answer.
     * @return array|null Keys author, license, licenseurl, sourceurl; null if no licence is given.
     */
    public static function parse_wikimedia_metadata(array $response): ?array {
        $pages = $response['query']['pages'] ?? [];
        $page = is_array($pages) ? reset($pages) : null;
        $info = $page['imageinfo'][0] ?? null;
        if (!is_array($info)) {
            return null;
        }
        $meta = $info['extmetadata'] ?? [];
        $text = static function (string $key) use ($meta): string {
            $value = (string) ($meta[$key]['value'] ?? '');
            $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return trim(preg_replace('/\s+/u', ' ', $value));
        };
        $license = $text('LicenseShortName');
        if ($license === '') {
            return null;
        }
        return [
            'author' => $text('Artist'),
            'license' => $license,
            'licenseurl' => self::is_allowed_url($text('LicenseUrl')) ? $text('LicenseUrl') : '',
            'sourceurl' => self::is_allowed_url((string) ($info['descriptionurl'] ?? '')) ? (string) $info['descriptionurl'] : '',
        ];
    }

    /**
     * Ask Wikimedia Commons for author and licence of a picture that came from there.
     *
     * @param \stored_file $file The picture.
     * @return array|null Keys attribution, licenseurl, sourceurl; null if not from Wikimedia or not available.
     */
    public static function fetch_wikimedia_attribution(\stored_file $file): ?array {
        $title = self::wikimedia_title_from_source($file->get_source());
        if ($title === null) {
            return null;
        }
        try {
            $client = \core\di::get(\core\http_client::class);
            $response = $client->get(self::WIKIMEDIA_API, [
                'query' => [
                    'action' => 'query',
                    'format' => 'json',
                    'prop' => 'imageinfo',
                    'iiprop' => 'extmetadata|url',
                    'titles' => $title,
                ],
                'timeout' => 10,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            debugging('Wikimedia Commons: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        $decoded = json_decode((string) $response->getBody(), true);
        $metadata = is_array($decoded) ? self::parse_wikimedia_metadata($decoded) : null;
        if (!$metadata) {
            return null;
        }
        $attribution = $metadata['author'] !== ''
            ? get_string('attributionwikimedia', 'mod_learningunit', $metadata)
            : get_string('attributionwikimedianoauthor', 'mod_learningunit', $metadata);
        return [
            'attribution' => \core_text::substr($attribution, 0, 255),
            'licenseurl' => $metadata['licenseurl'],
            'sourceurl' => $metadata['sourceurl'],
        ];
    }

    /**
     * Address of the image pool from the plugin settings, without a slash at the end.
     *
     * @return string Empty if no image pool is set.
     */
    public static function get_imagepool_url(): string {
        $url = rtrim(trim((string) get_config('mod_learningunit', 'imagepoolurl')), '/');
        return self::is_allowed_url($url) ? $url : '';
    }

    /**
     * Read the address a file was downloaded from (source field of the file).
     *
     * @param string|null $source The source field; repositories store a serialised object.
     * @return string
     */
    private static function source_url(?string $source): string {
        $source = (string) $source;
        // The repository stores a serialised object; the address is read without unserialize().
        if (preg_match('/s:6:"source";s:\d+:"([^"]*)";/', $source, $matches)) {
            return $matches[1];
        }
        return $source;
    }

    /**
     * Id of an image-pool picture from the source field of a stored file.
     *
     * Direct links of the pool look like <pool>/datei/<id>/voll/<name> or <pool>/datei.php?id=<id>.
     *
     * @param string|null $source The source field of the file.
     * @param string $poolurl Address of the image pool.
     * @return string|null 32 hex characters, null if the file does not come from the pool.
     */
    public static function imagepool_id_from_source(?string $source, string $poolurl): ?string {
        if ($poolurl === '') {
            return null;
        }
        $url = self::source_url($source);
        if (stripos($url, $poolurl . '/') !== 0) {
            return null;
        }
        $rest = substr($url, strlen($poolurl) + 1);
        if (preg_match('#^datei/([a-f0-9]{32})/#', $rest, $matches)) {
            return $matches[1];
        }
        if (preg_match('#^datei\.php\?(?:.*&)?id=([a-f0-9]{32})(?:&|$)#', $rest, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * Attribution from an answer of the image pool (metadaten.php).
     *
     * @param array $response The decoded JSON answer.
     * @return array|null Keys attribution, licenseurl, sourceurl, author, moodlelicense; null if incomplete.
     */
    public static function parse_imagepool_metadata(array $response): ?array {
        $text = static fn(string $key): string => trim(clean_param((string) ($response[$key] ?? ''), PARAM_TEXT));
        $title = $text('titel');
        $author = $text('urheber');
        $license = $text('lizenz_name');
        if ($license === '') {
            return null;
        }
        $a = ['title' => $title, 'author' => $author, 'license' => $license, 'source' => $text('quelle')];
        $attribution = get_string($author !== '' ? 'attributionimagepool' : 'attributionimagepoolnoauthor', 'mod_learningunit', $a);
        $licenseurl = (string) ($response['lizenz_url'] ?? '');
        $sourceurl = (string) ($response['detail_url'] ?? '');
        return [
            'attribution' => \core_text::substr(trim($attribution, ' ,'), 0, 255),
            'licenseurl' => self::is_allowed_url($licenseurl) ? $licenseurl : '',
            'sourceurl' => self::is_allowed_url($sourceurl) ? $sourceurl : '',
            'author' => $author,
            // Moodle short names contain dots (cc-4.0), so PARAM_ALPHANUMEXT would break them.
            'moodlelicense' => (string) preg_replace('/[^a-z0-9._-]/i', '', (string) ($response['moodle_lizenz'] ?? '')),
        ];
    }

    /**
     * Ask the image pool for title, author and licence of a picture that came from there.
     *
     * Author and licence are also stored with the file, so they appear in other places of Moodle too.
     *
     * @param \stored_file $file The picture.
     * @return array|null Keys attribution, licenseurl, sourceurl; null if not from the pool or not available.
     */
    public static function fetch_imagepool_attribution(\stored_file $file): ?array {
        global $CFG;
        $poolurl = self::get_imagepool_url();
        $id = self::imagepool_id_from_source($file->get_source(), $poolurl);
        if ($id === null) {
            return null;
        }
        try {
            $client = \core\di::get(\core\http_client::class);
            $response = $client->get($poolurl . '/metadaten.php', [
                'query' => ['id' => $id],
                'timeout' => 10,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            debugging('Image pool: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        $decoded = json_decode((string) $response->getBody(), true);
        $metadata = is_array($decoded) ? self::parse_imagepool_metadata($decoded) : null;
        if (!$metadata) {
            return null;
        }
        require_once($CFG->libdir . '/licenselib.php');
        if ($metadata['moodlelicense'] !== '' && \license_manager::get_license_by_shortname($metadata['moodlelicense'])) {
            $file->set_license($metadata['moodlelicense']);
        }
        if ($metadata['author'] !== '') {
            $file->set_author(\core_text::substr($metadata['author'], 0, 255));
        }
        return [
            'attribution' => $metadata['attribution'],
            'licenseurl' => $metadata['licenseurl'],
            'sourceurl' => $metadata['sourceurl'],
        ];
    }

    /**
     * Attribution of a picture from a known source: the image pool or Wikimedia Commons.
     *
     * @param \stored_file $file The picture.
     * @return array|null Keys attribution, licenseurl, sourceurl; null if the source is unknown.
     */
    public static function fetch_external_attribution(\stored_file $file): ?array {
        return self::fetch_imagepool_attribution($file) ?? self::fetch_wikimedia_attribution($file);
    }

    /**
     * Count pictures in rich text that are loaded from other servers.
     *
     * Pictures of the unit itself (@@PLUGINFILE@@) and of this site do not count.
     *
     * @param string $html The stored text.
     * @param string $wwwroot The address of this site.
     * @return int
     */
    public static function count_external_images(string $html, string $wwwroot): int {
        if (!preg_match_all('/<img\b[^>]*?\bsrc\s*=\s*(["\']?)([^"\'\s>]+)\1/i', $html, $matches)) {
            return 0;
        }
        $site = preg_replace('#^https?:#i', '', rtrim($wwwroot, '/')) . '/';
        $count = 0;
        foreach ($matches[2] as $src) {
            $src = html_entity_decode($src, ENT_QUOTES | ENT_HTML5);
            if (!preg_match('#^(https?:)?//#i', $src)) {
                continue;
            }
            if (stripos(preg_replace('#^https?:#i', '', $src), $site) !== 0) {
                $count++;
            }
        }
        return $count;
    }
}
