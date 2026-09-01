<?php

declare(strict_types=1);

namespace Veloom\Media;

/**
 * Sanitizes SVG markup for safe inline delivery via the API.
 *
 * SVG files can contain embedded JavaScript (event handlers, <script> tags,
 * javascript: hrefs, data: URIs) that execute in the browser when rendered
 * inline. This sanitizer strips those attack vectors while preserving the
 * visual presentation of the graphic.
 *
 * Approach
 * --------
 * 1. Parse the SVG as a DOMDocument.
 * 2. Remove all <script> elements and all elements with event-handler
 *    attributes (onclick, onload, etc.).
 * 3. Remove all `href` and `xlink:href` attributes that start with
 *    `javascript:` or `data:`.
 * 4. Remove `<foreignObject>` elements entirely (can embed HTML).
 * 5. Re-serialise to a clean UTF-8 string.
 *
 * The `veloom/svg_allowed_tags` and `veloom/svg_allowed_attrs`
 * filters allow project-level customisation of the allowlists.
 */
final class SvgSanitizer
{
    /** @var array<int, string> */
    private const DANGEROUS_ELEMENTS = ['script', 'foreignObject', 'iframe', 'use'];

    /** @var array<int, string> */
    private const EVENT_ATTR_PREFIXES = ['on'];

    /**
     * @return array{svg: string|null, error: string|null}
     */
    public function sanitize(string $rawSvg): array
    {
        if (trim($rawSvg) === '') {
            return ['svg' => null, 'error' => 'Empty SVG content.'];
        }

        // Verify it looks like SVG before loading into DOM.
        if (stripos($rawSvg, '<svg') === false) {
            return ['svg' => null, 'error' => 'Content does not appear to be SVG.'];
        }

        $useInternalErrors = libxml_use_internal_errors(true);
        $dom               = new \DOMDocument('1.0', 'UTF-8');

        // Wrap in a root to handle SVG fragments without XML declaration.
        $loaded = $dom->loadXML(
            '<?xml version="1.0" encoding="UTF-8"?>' . $rawSvg,
            LIBXML_NONET | LIBXML_NOERROR
        );

        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        if (! $loaded) {
            return ['svg' => null, 'error' => 'Could not parse SVG as valid XML.'];
        }

        // Remove dangerous elements.
        $this->removeDangerousElements($dom);

        // Strip dangerous attributes from all remaining elements.
        $this->stripDangerousAttributes($dom);

        // Re-serialise just the <svg> root.
        $svgElements = $dom->getElementsByTagName('svg');

        if ($svgElements->length === 0) {
            return ['svg' => null, 'error' => 'No <svg> root element found after sanitization.'];
        }

        $svg = $dom->saveXML($svgElements->item(0));

        if ($svg === false || $svg === '') {
            return ['svg' => null, 'error' => 'Could not serialise sanitized SVG.'];
        }

        // Allow project-level post-processing.
        $svg = (string) apply_filters('veloom/svg_sanitized', $svg, $rawSvg);

        return ['svg' => $svg, 'error' => null];
    }

    private function removeDangerousElements(\DOMDocument $dom): void
    {
        $dangerous = apply_filters('veloom/svg_dangerous_elements', self::DANGEROUS_ELEMENTS);

        foreach ((array) $dangerous as $tag) {
            $tag = (string) $tag;

            // Use a while loop because removal changes the live NodeList.
            while (true) {
                $nodes = $dom->getElementsByTagName($tag);

                if ($nodes->length === 0) {
                    break;
                }

                $node = $nodes->item(0);

                if ($node && $node->parentNode) {
                    $node->parentNode->removeChild($node);
                } else {
                    break;
                }
            }
        }
    }

    private function stripDangerousAttributes(\DOMDocument $dom): void
    {
        $allElements = $dom->getElementsByTagName('*');
        $toRemove    = [];

        foreach ($allElements as $element) {
            if (! $element instanceof \DOMElement) {
                continue;
            }

            foreach ($element->attributes as $attr) {
                if (! $attr instanceof \DOMAttr) {
                    continue;
                }

                $name  = strtolower($attr->name);
                $value = strtolower(trim($attr->value));

                // Namespaced attributes report ->name without the prefix (e.g.
                // xlink:href → "href"); include the prefixed form for matching.
                $qualified = $attr->prefix !== '' ? strtolower($attr->prefix . ':' . $attr->localName) : $name;

                // Remove event-handler attributes (onclick, onload, onerror…).
                foreach (self::EVENT_ATTR_PREFIXES as $prefix) {
                    if (str_starts_with($name, $prefix) || str_starts_with($qualified, $prefix)) {
                        $toRemove[] = [$element, $attr];
                        continue 2;
                    }
                }

                // Remove javascript: and data: URIs from href / src / action.
                $urlAttrs      = ['href', 'xlink:href', 'src', 'action'];
                $isUrlAttr     = in_array($name, $urlAttrs, true) || in_array($qualified, $urlAttrs, true);
                $isDangerousUri = str_starts_with($value, 'javascript:') || str_starts_with($value, 'data:');

                if ($isUrlAttr && $isDangerousUri) {
                    $toRemove[] = [$element, $attr];
                }
            }
        }

        // Remove after iteration to avoid modifying the live NodeList.
        foreach ($toRemove as [$element, $attrNode]) {
            /** @var \DOMElement $element */
            /** @var \DOMAttr $attrNode */
            // Remove the attribute node directly. removeAttribute() by name does
            // NOT remove namespaced attributes (e.g. xlink:href, whose ->name is
            // reported as "href" with prefix "xlink"), which would leave a
            // javascript:/data: URI in place — a real XSS bypass. Removing the
            // node itself works for both plain and namespaced attributes.
            if ($attrNode->parentNode !== null) {
                $element->removeAttributeNode($attrNode);
            }
        }
    }
}
