<?php

declare(strict_types=1);

namespace Veloom\Omnichannel;

use League\HTMLToMarkdown\HtmlConverter;
use Veloom\Settings\SettingsRepository;

/**
 * AdaptiveContentEngine — Phase 29: Omnichannel Content Distribution
 *
 * Two responsibilities:
 *
 * 1. **Channel-aware content shaping** — strips or transforms a post payload
 *    to match a target channel's field whitelist, image preset, and content
 *    format. Called by OmnichannelController before returning a response.
 *
 * 2. **Multi-format export** — produces all available representations of a
 *    single content item: HTML, Markdown, plain text, JSON-LD, AMP, RSS item.
 *    Powers the `GET /content/{id}/formats` endpoint.
 */
final class AdaptiveContentEngine
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ChannelRegistry $channels,
    ) {
    }

    // ------------------------------------------------------------------
    // Channel-aware shaping
    // ------------------------------------------------------------------

    /**
     * Shape a post payload for a specific delivery channel.
     *
     * Applies:
     *   - Field whitelist (removes fields not in the whitelist)
     *   - Image preset (rewrites featured_image URLs)
     *   - Content format transformation (html / markdown / plaintext / json)
     *   - Excerpt truncation
     *   - Per-channel `veloom/channel_transform_{channel}` filter
     *
     * @param  array<string, mixed> $post    Transformed post payload from PostTransformer.
     * @param  string               $channel Channel slug.
     * @return array<string, mixed>
     */
    public function shapeForChannel(array $post, string $channel): array
    {
        $definition = $this->channels->get($channel);

        if ($definition === null) {
            return $post;
        }

        // 1. Field whitelist.
        if (! empty($definition['field_whitelist'])) {
            $post = array_intersect_key($post, array_flip($definition['field_whitelist']));
        }

        // 2. Image preset transformation.
        if (isset($post['featured_image']) && is_array($post['featured_image'])) {
            $post['featured_image'] = $this->applyImagePreset(
                $post['featured_image'],
                $definition['image_preset']
            );
        }

        // 3. Content format transformation.
        if (isset($post['content'])) {
            $post['content'] = $this->transformContent(
                (string) $post['content'],
                (string) $definition['content_format'],
                (bool) $definition['strip_html']
            );
        }

        // 4. Excerpt truncation.
        if (
            isset($post['excerpt']) &&
            $definition['max_excerpt_length'] !== null &&
            strlen((string) $post['excerpt']) > $definition['max_excerpt_length']
        ) {
            $post['excerpt'] = mb_substr((string) $post['excerpt'], 0, (int) $definition['max_excerpt_length']) . '…';
        }

        // 5. Attach channel metadata.
        $post['_channel'] = [
            'name'           => $definition['name'],
            'label'          => $definition['label'],
            'content_format' => $definition['content_format'],
        ];

        // 6. Per-channel filter for custom transformations.
        return (array) apply_filters("veloom/channel_transform_{$channel}", $post, $definition);
    }

    // ------------------------------------------------------------------
    // Multi-format export
    // ------------------------------------------------------------------

    /**
     * Return all available representations of a post.
     *
     * Powers `GET /content/{id}/formats`.
     *
     * @param  array<string, mixed> $post  Transformed post payload.
     * @return array<string, array<string, mixed>>
     */
    public function allFormats(array $post): array
    {
        $rawContent = (string) ($post['content'] ?? '');
        $formats    = [];

        // HTML — the canonical format, returned as-is.
        $formats['html'] = [
            'format'  => 'html',
            'content' => $rawContent,
            'length'  => strlen($rawContent),
        ];

        // Markdown — best-effort HTML→Markdown conversion.
        $markdown = $this->htmlToMarkdown($rawContent);
        $formats['markdown'] = [
            'format'  => 'markdown',
            'content' => $markdown,
            'length'  => strlen($markdown),
        ];

        // Plain text — strip all tags.
        $plaintext = $this->htmlToPlaintext($rawContent);
        $formats['plaintext'] = [
            'format'  => 'plaintext',
            'content' => $plaintext,
            'length'  => strlen($plaintext),
        ];

        // JSON-LD — Schema.org markup (forwarded from StructuredDataPublisher).
        $formats['json-ld'] = [
            'format'  => 'json-ld',
            'content' => null, // Populated by StructuredDataPublisher::generate()
            'note'    => 'Use GET /content/{id}/schema-org for full JSON-LD payload',
        ];

        // AMP — stripped HTML subset for Accelerated Mobile Pages.
        $amp = $this->toAmp($rawContent);
        $formats['amp'] = [
            'format'  => 'amp',
            'content' => $amp,
            'length'  => strlen($amp),
        ];

        // RSS item — XML-ready excerpt with CDATA content.
        $rssItem = $this->toRssItem($post);
        $formats['rss-item'] = [
            'format'  => 'rss-item',
            'content' => $rssItem,
            'length'  => strlen($rssItem),
        ];

        // Allow third-party formats via filter.
        return (array) apply_filters('veloom/content_formats', $formats, $post);
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Apply a channel image preset to a featured_image array.
     *
     * @param  array<string, mixed> $image
     * @param  array<string, mixed> $preset
     * @return array<string, mixed>
     */
    private function applyImagePreset(array $image, array $preset): array
    {
        if ($preset['format'] === 'none') {
            // Voice channel and similar — strip image entirely.
            return [];
        }

        // Build a transform URL using the existing veloom media transform pattern.
        $baseUrl = (string) ($image['url'] ?? '');

        if ($baseUrl === '') {
            return $image;
        }

        $params = [];

        if ($preset['width']   > 0) {
            $params['w'] = $preset['width'];
        }
        if ($preset['height']  > 0) {
            $params['h'] = $preset['height'];
        }
        if ($preset['quality'] > 0) {
            $params['q'] = $preset['quality'];
        }
        if ($preset['format']  !== '') {
            $params['f'] = $preset['format'];
        }

        $transformUrl = add_query_arg($params, $baseUrl);

        return array_merge($image, [
            'url'     => $transformUrl,
            'width'   => $preset['width']  > 0 ? $preset['width']  : ($image['width']  ?? null),
            'height'  => $preset['height'] > 0 ? $preset['height'] : ($image['height'] ?? null),
            'format'  => $preset['format'],
            'quality' => $preset['quality'],
        ]);
    }

    /**
     * Transform content to the requested format.
     */
    private function transformContent(string $html, string $format, bool $stripHtml): string
    {
        return match ($format) {
            'plaintext' => $this->htmlToPlaintext($html),
            'markdown'  => $this->htmlToMarkdown($html),
            'json'      => (string) json_encode(['raw' => $html], JSON_UNESCAPED_UNICODE),
            default     => $stripHtml ? $this->htmlToPlaintext($html) : $html,
        };
    }

    /**
     * Convert HTML to readable plain text.
     * Preserves paragraph breaks, strips all tags.
     */
    private function htmlToPlaintext(string $html): string
    {
        // Replace block elements with newlines before stripping.
        $text = preg_replace(
            ['/<\/?(p|div|br|h[1-6]|li|blockquote)[^>]*>/i'],
            ["\n"],
            $html
        ) ?? $html;

        $text = wp_strip_all_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Best-effort HTML to Markdown conversion.
     * Handles headings, bold, italic, links, lists, code.
     */
    /**
     * Convert HTML to Markdown using `league/html-to-markdown`.
     *
     * Handles nested structures (tables, code blocks, blockquotes, ordered /
     * unordered lists) that the previous regex pipeline could not convert
     * correctly. Falls back to the regex pipeline when the library is
     * unavailable (e.g. in Free builds that don't include vendor/).
     */
    private function htmlToMarkdown(string $html): string
    {
        if ($html === '') {
            return '';
        }

        if (class_exists(HtmlConverter::class)) {
            try {
                $converter = new HtmlConverter([
                    'strip_tags'   => true,
                    'hard_break'   => true,
                    'header_style' => 'atx', // # H1 style
                    'bold_style'   => '**',
                    'italic_style' => '*',
                ]);
                $md = $converter->convert($html);
                // Normalise excessive blank lines (library can produce 3+).
                $md = (string) preg_replace('/\n{3,}/', "\n\n", $md);
                return trim($md);
            } catch (\Throwable $e) {
                // Fall through to the regex fallback below.
            }
        }

        // Regex fallback (handles simple HTML without a complex DOM).
        return $this->htmlToMarkdownFallback($html);
    }

    /**
     * Regex-based HTML→Markdown fallback for environments where the
     * `league/html-to-markdown` Composer package is not available.
     */
    private function htmlToMarkdownFallback(string $html): string
    {
        $md = $html;

        // Headings.
        for ($i = 6; $i >= 1; $i--) {
            $hashes = str_repeat('#', $i);
            $md = preg_replace("/<h{$i}[^>]*>(.*?)<\/h{$i}>/si", "\n{$hashes} \$1\n", $md) ?? $md;
        }

        // Bold / italic.
        $md = preg_replace('/<(strong|b)[^>]*>(.*?)<\/\1>/si', '**$2**', $md) ?? $md;
        $md = preg_replace('/<(em|i)[^>]*>(.*?)<\/\1>/si', '*$2*', $md) ?? $md;

        // Code.
        $md = preg_replace('/<code[^>]*>(.*?)<\/code>/si', '`$1`', $md) ?? $md;
        $md = preg_replace('/<pre[^>]*>(.*?)<\/pre>/si', "\n```\n\$1\n```\n", $md) ?? $md;

        // Links.
        $md = preg_replace('/<a[^>]+href=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/si', '[$2]($1)', $md) ?? $md;

        // Lists.
        $md = preg_replace('/<li[^>]*>(.*?)<\/li>/si', "- \$1\n", $md) ?? $md;
        $md = preg_replace('/<\/?(ul|ol)[^>]*>/i', "\n", $md) ?? $md;

        // Paragraphs and line breaks.
        $md = preg_replace('/<\/p>/i', "\n\n", $md) ?? $md;
        $md = preg_replace('/<br\s*\/?>/i', "\n", $md) ?? $md;

        $md = wp_strip_all_tags($md);
        $md = html_entity_decode($md, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $md = preg_replace('/\n{3,}/', "\n\n", $md) ?? $md;

        return trim($md);
    }

    /**
     * Produce a minimal AMP-compatible HTML subset.
     * Replaces <img> with <amp-img>, removes unsupported attributes.
     */
    private function toAmp(string $html): string
    {
        // Replace img with amp-img.
        $amp = preg_replace(
            '/<img([^>]+)>/i',
            '<amp-img$1 layout="responsive"></amp-img>',
            $html
        ) ?? $html;

        // Remove inline event handlers and style attributes.
        $amp = preg_replace('/\s(on\w+|style)="[^"]*"/i', '', $amp) ?? $amp;

        // Remove script tags.
        $amp = preg_replace('/<script[^>]*>.*?<\/script>/si', '', $amp) ?? $amp;

        return $amp;
    }

    /**
     * Build an RSS item XML string from a post payload.
     *
     * @param array<string, mixed> $post
     */
    private function toRssItem(array $post): string
    {
        $title       = esc_html((string) ($post['title']        ?? ''));
        $link        = esc_url((string)  ($post['permalink']    ?? ''));
        $pubDate     = (string)           ($post['published_at'] ?? '');
        $description = (string)           ($post['excerpt']     ?? $post['content'] ?? '');
        $guid        = esc_url($link);

        return sprintf(
            "<item>\n"
            . "  <title>%s</title>\n"
            . "  <link>%s</link>\n"
            . "  <pubDate>%s</pubDate>\n"
            . "  <guid isPermaLink=\"true\">%s</guid>\n"
            . "  <description><![CDATA[%s]]></description>\n"
            . "</item>",
            $title,
            $link,
            $pubDate !== '' ? gmdate('r', (int) strtotime($pubDate)) : '',
            $guid,
            $description
        );
    }
}
