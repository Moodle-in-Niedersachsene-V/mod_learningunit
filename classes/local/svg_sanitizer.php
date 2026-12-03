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
 * Cleans SVG graphics written by the AI.
 *
 * SVG can contain scripts, event handlers and links to other servers. The
 * graphic is therefore parsed without network access and entities and copied
 * element by element into a new document: only drawing elements and
 * presentation attributes from an allow-list are kept, links may only point
 * inside the graphic. Anything else is dropped.
 *
 * @package    mod_learningunit
 * @copyright  2026 Moodle in Niedersachsen e. V.
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class svg_sanitizer {
    /** @var string Namespace of SVG. */
    private const NS = 'http://www.w3.org/2000/svg';

    /** @var int Maximum size of the SVG code in bytes. */
    public const MAX_BYTES = 300000;

    /** @var int Maximum number of elements. */
    private const MAX_ELEMENTS = 5000;

    /** @var string[] Elements that are kept. */
    private const ELEMENTS = [
        'svg', 'g', 'defs', 'title', 'desc', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'path',
        'text', 'tspan', 'linearGradient', 'radialGradient', 'stop', 'marker', 'symbol', 'use', 'clipPath', 'pattern',
    ];

    /** @var string[] Attributes that are kept (presentation and geometry). */
    private const ATTRIBUTES = [
        'id', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'dx', 'dy', 'width', 'height',
        'd', 'points', 'transform', 'viewBox', 'preserveAspectRatio', 'fill', 'fill-opacity', 'fill-rule', 'stroke',
        'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-opacity', 'stroke-miterlimit',
        'opacity', 'font-family', 'font-size', 'font-weight', 'font-style', 'text-anchor', 'dominant-baseline',
        'alignment-baseline', 'letter-spacing', 'text-decoration', 'offset', 'stop-color', 'stop-opacity',
        'gradientUnits', 'gradientTransform', 'spreadMethod', 'markerWidth', 'markerHeight', 'refX', 'refY', 'orient',
        'markerUnits', 'marker-start', 'marker-mid', 'marker-end', 'clip-path', 'clipPathUnits', 'patternUnits',
        'patternTransform', 'rotate', 'textLength', 'lengthAdjust', 'visibility', 'display', 'href', 'style',
    ];

    /**
     * Clean SVG code.
     *
     * @param string $raw The answer of the AI.
     * @return string|null Clean SVG document, or null if no usable graphic was found.
     */
    public static function clean(string $raw): ?string {
        $start = stripos($raw, '<svg');
        $end = strripos($raw, '</svg>');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $code = substr($raw, $start, $end - $start + 6);
        if (strlen($code) > self::MAX_BYTES || preg_match('~<!(DOCTYPE|ENTITY)~i', $code)) {
            return null;
        }
        if (!preg_match('~^<svg[^>]*\sxmlns\s*=~i', $code)) {
            $code = '<svg xmlns="' . self::NS . '"' . substr($code, 4);
        }

        $source = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $source->loadXML($code, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $source->documentElement : null;
        if (!$root || $root->localName !== 'svg' || $root->namespaceURI !== self::NS) {
            return null;
        }

        $target = new \DOMDocument('1.0', 'UTF-8');
        $count = 0;
        $svg = self::copy_element($root, $target, $count);
        if (!$svg || $count > self::MAX_ELEMENTS) {
            return null;
        }
        if (!$svg->hasAttribute('viewBox')) {
            $width = (float) $svg->getAttribute('width');
            $height = (float) $svg->getAttribute('height');
            if ($width <= 0 || $height <= 0) {
                return null;
            }
            $svg->setAttribute('viewBox', '0 0 ' . $width . ' ' . $height);
        }
        $target->appendChild($svg);
        return $target->saveXML($svg);
    }

    /**
     * Copy an allowed element with its allowed attributes and children.
     *
     * @param \DOMElement $element The element of the AI.
     * @param \DOMDocument $target The new document.
     * @param int $count Number of copied elements so far.
     * @return \DOMElement|null Null if the element is not allowed.
     */
    private static function copy_element(\DOMElement $element, \DOMDocument $target, int &$count): ?\DOMElement {
        if ($element->namespaceURI !== self::NS || !in_array($element->localName, self::ELEMENTS, true)) {
            return null;
        }
        if (++$count > self::MAX_ELEMENTS) {
            return null;
        }
        $copy = $target->createElementNS(self::NS, $element->localName);
        foreach ($element->attributes as $attribute) {
            $name = $attribute->localName;
            if (!in_array($name, self::ATTRIBUTES, true)) {
                continue;
            }
            // Only the plain SVG and the XLink namespace; xlink:href becomes href.
            if ($attribute->namespaceURI !== null && $attribute->namespaceURI !== 'http://www.w3.org/1999/xlink') {
                continue;
            }
            $value = $name === 'style' ? self::clean_style($attribute->value) : self::clean_value($name, $attribute->value);
            if ($value !== null && $value !== '') {
                $copy->setAttribute($name, $value);
            }
        }
        self::copy_children($element, $copy, $target, $count);
        return $copy;
    }

    /**
     * Copy the allowed children of an element.
     *
     * Links (a) are removed, but their content is kept.
     *
     * @param \DOMElement $element The element of the AI.
     * @param \DOMElement $copy The copy in the new document.
     * @param \DOMDocument $target The new document.
     * @param int $count Number of copied elements so far.
     */
    private static function copy_children(\DOMElement $element, \DOMElement $copy, \DOMDocument $target, int &$count): void {
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === 'a' && $child->namespaceURI === self::NS) {
                self::copy_children($child, $copy, $target, $count);
            } else if ($child instanceof \DOMElement) {
                $childcopy = self::copy_element($child, $target, $count);
                if ($childcopy) {
                    $copy->appendChild($childcopy);
                }
            } else if ($child instanceof \DOMText && in_array($element->localName, ['text', 'tspan', 'title', 'desc'], true)) {
                $copy->appendChild($target->createTextNode($child->data));
            }
        }
    }

    /**
     * Check the value of an attribute.
     *
     * @param string $name Attribute name.
     * @param string $value Value.
     * @return string|null Null if the value is not allowed.
     */
    private static function clean_value(string $name, string $value): ?string {
        $value = trim($value);
        if ($name === 'href') {
            // Links only to elements of the same graphic.
            return preg_match('~^#[A-Za-z_][\w.-]*$~', $value) ? $value : null;
        }
        if (preg_match('~(javascript|vbscript|data)\s*:|expression\s*\(|@import|[<>\\\\]~i', $value)) {
            return null;
        }
        // References with url() may only point inside the graphic.
        if (stripos($value, 'url') !== false) {
            $rest = preg_replace('~url\(\s*#[A-Za-z_][\w.-]*\s*\)~', '', $value);
            if (stripos($rest, 'url') !== false) {
                return null;
            }
        }
        return $value;
    }

    /**
     * Keep only allowed properties of a style attribute.
     *
     * @param string $style The style attribute.
     * @return string
     */
    private static function clean_style(string $style): string {
        $kept = [];
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = strtolower(trim($parts[0]));
            if ($property === 'style' || $property === 'href' || !in_array($property, self::ATTRIBUTES, true)) {
                continue;
            }
            $value = self::clean_value($property, $parts[1]);
            if ($value !== null && $value !== '') {
                $kept[] = $property . ': ' . $value;
            }
        }
        return implode('; ', $kept);
    }
}
