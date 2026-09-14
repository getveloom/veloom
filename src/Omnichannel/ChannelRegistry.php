<?php

declare(strict_types=1);

namespace Veloom\Omnichannel;

/**
 * ChannelRegistry — Phase 29: Omnichannel Content Distribution
 *
 * Defines named delivery channels (web, mobile-app, email-newsletter, voice,
 * signage) with per-channel field whitelists, image transform presets, and
 * content format overrides. Third-party plugins register custom channels via
 * the `veloom/register_channels` filter.
 *
 * Each channel definition:
 * @phpstan-type ChannelDefinition array{
 *     name: string,
 *     label: string,
 *     field_whitelist: string[],
 *     image_preset: array{width: int, height: int, format: string, quality: int},
 *     content_format: 'html'|'markdown'|'plaintext'|'json',
 *     strip_html: bool,
 *     max_excerpt_length: int|null,
 *     meta: array<string, mixed>
 * }
 */
final class ChannelRegistry
{
    /**
     * Built-in channel definitions.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $channels = [];

    /** Whether the registry has been initialised (filters applied). */
    private bool $initialised = false;

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Returns all registered channels, including custom ones from the filter.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        $this->initialise();
        return $this->channels;
    }

    /**
     * Returns a single channel definition by slug.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $channel): ?array
    {
        $this->initialise();
        return $this->channels[$channel] ?? null;
    }

    /**
     * Returns true when a channel slug is registered.
     */
    public function has(string $channel): bool
    {
        $this->initialise();
        return isset($this->channels[$channel]);
    }

    /**
     * Returns the list of all registered channel slugs.
     *
     * @return string[]
     */
    public function slugs(): array
    {
        $this->initialise();
        return array_keys($this->channels);
    }

    // ------------------------------------------------------------------
    // Initialisation
    // ------------------------------------------------------------------

    /**
     * Populate built-in channels and merge third-party registrations.
     * Called lazily on first access so filters run after plugins are loaded.
     */
    private function initialise(): void
    {
        if ($this->initialised) {
            return;
        }

        $this->channels = $this->builtInChannels();

        // Third-party registration via filter.
        $custom = apply_filters('veloom/register_channels', []);

        if (is_array($custom)) {
            foreach ($custom as $slug => $definition) {
                if (! is_string($slug) || ! preg_match('/^[a-z0-9_\-]+$/i', $slug)) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log('[veloom][ChannelRegistry] Ignored channel with invalid slug: ' . print_r($slug, true));
                    }
                    continue;
                }

                if (! is_array($definition)) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log("[veloom][ChannelRegistry] Ignored channel '$slug': definition must be array");
                    }
                    continue;
                }

                // Custom channels cannot override built-ins.
                if (isset($this->channels[$slug])) {
                    if (defined('WP_DEBUG') && WP_DEBUG) {
                        error_log("[veloom][ChannelRegistry] Ignored attempt to override built-in channel: $slug");
                    }
                    continue;
                }

                $this->channels[$slug] = $this->normalise($slug, $definition);
            }
        }

        $this->initialised = true;
    }

    /**
     * Built-in channel definitions covering the five primary delivery targets.
     *
     * The `veloom/builtin_channels` filter allows teams to adjust presets
     * (e.g. change the mobile image width) without waiting for a plugin release.
     * Only modifications to *existing* keys are honoured; new slugs added via
     * this filter are silently ignored — use `veloom/register_channels` instead.
     *
     * Example: widen the mobile image to 1024px
     * ```php
     * add_filter('veloom/builtin_channels', function (array $channels): array {
     *     $channels['mobile-app']['image_preset']['width'] = 1024;
     *     return $channels;
     * });
     * ```
     *
     * @return array<string, array<string, mixed>>
     */
    private function builtInChannels(): array
    {
        $defaults = [
            'web' => [
                'name'              => 'web',
                'label'             => 'Web',
                'field_whitelist'   => [], // empty = all fields
                'image_preset'      => ['width' => 1200, 'height' => 0, 'format' => 'webp', 'quality' => 85],
                'content_format'    => 'html',
                'strip_html'        => false,
                'max_excerpt_length' => null,
                'meta'              => [],
            ],
            'mobile-app' => [
                'name'              => 'mobile-app',
                'label'             => 'Mobile App',
                'field_whitelist'   => ['id', 'title', 'slug', 'excerpt', 'content', 'featured_image', 'categories', 'tags', 'author', 'published_at'],
                'image_preset'      => ['width' => 800, 'height' => 0, 'format' => 'webp', 'quality' => 75],
                'content_format'    => 'html',
                'strip_html'        => false,
                'max_excerpt_length' => 300,
                'meta'              => ['compressed' => true],
            ],
            'email-newsletter' => [
                'name'              => 'email-newsletter',
                'label'             => 'Email Newsletter',
                'field_whitelist'   => ['id', 'title', 'slug', 'excerpt', 'featured_image', 'author', 'published_at', 'permalink'],
                'image_preset'      => ['width' => 600, 'height' => 0, 'format' => 'jpg', 'quality' => 80],
                'content_format'    => 'html',
                'strip_html'        => false,
                'max_excerpt_length' => 500,
                'meta'              => ['inline_styles' => true],
            ],
            'voice' => [
                'name'              => 'voice',
                'label'             => 'Voice / Audio',
                'field_whitelist'   => ['id', 'title', 'slug', 'content', 'excerpt', 'author', 'published_at'],
                'image_preset'      => ['width' => 0, 'height' => 0, 'format' => 'none', 'quality' => 0],
                'content_format'    => 'plaintext',
                'strip_html'        => true,
                'max_excerpt_length' => 1000,
                'meta'              => ['ssml_ready' => true],
            ],
            'signage' => [
                'name'              => 'signage',
                'label'             => 'Digital Signage',
                'field_whitelist'   => ['id', 'title', 'excerpt', 'featured_image', 'categories'],
                'image_preset'      => ['width' => 1920, 'height' => 1080, 'format' => 'jpg', 'quality' => 90],
                'content_format'    => 'plaintext',
                'strip_html'        => true,
                'max_excerpt_length' => 200,
                'meta'              => ['fullscreen' => true],
            ],
        ];

        /**
         * Filter the built-in channel definitions.
         *
         * Only modifications to *existing* channel keys are applied. Adding new
         * slugs here has no effect — use `veloom/register_channels` for that.
         * Structural keys (name) cannot be overridden to preserve internal
         * channel identity.
         *
         * @param array<string, array<string, mixed>> $channels The default built-in channel map.
         */
        $filtered = (array) apply_filters('veloom/builtin_channels', $defaults);

        // Merge filtered values back — only for keys that existed in $defaults.
        // This prevents the filter from injecting new channels through this path
        // and ensures the `name` key is never overridden.
        $merged = $defaults;
        foreach ($defaults as $slug => $defaultDef) {
            if (! isset($filtered[$slug]) || ! is_array($filtered[$slug])) {
                continue;
            }
            $override = $filtered[$slug];
            // Deep-merge image_preset sub-array if provided.
            if (isset($override['image_preset']) && is_array($override['image_preset'])) {
                $override['image_preset'] = array_merge($defaultDef['image_preset'], $override['image_preset']);
            }
            // Preserve the canonical name key.
            $override['name'] = $slug;
            $merged[$slug] = array_merge($defaultDef, $override);
        }

        return $merged;
    }

    /**
     * Normalise a custom channel definition with safe defaults.
     *
     * @param  array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function normalise(string $slug, array $definition): array
    {
        return [
            'name'              => $slug,
            'label'             => (string) ($definition['label'] ?? ucfirst($slug)),
            'field_whitelist'   => array_values(array_filter(
                (array) ($definition['field_whitelist'] ?? []),
                fn ($f) => is_string($f) && preg_match('/^[a-z0-9_]+$/i', $f)
            )),
            'image_preset'      => [
                'width'   => max(0, (int) ($definition['image_preset']['width']  ?? 0)),
                'height'  => max(0, (int) ($definition['image_preset']['height'] ?? 0)),
                'format'  => in_array($definition['image_preset']['format'] ?? '', ['jpg', 'webp', 'png', 'avif', 'none'], true)
                             ? $definition['image_preset']['format'] : 'webp',
                'quality' => max(1, min(100, (int) ($definition['image_preset']['quality'] ?? 85))),
            ],
            'content_format'    => in_array($definition['content_format'] ?? '', ['html', 'markdown', 'plaintext', 'json'], true)
                                   ? $definition['content_format'] : 'html',
            'strip_html'        => (bool) ($definition['strip_html'] ?? false),
            'max_excerpt_length' => isset($definition['max_excerpt_length'])
                                    ? max(1, (int) $definition['max_excerpt_length'])
                                    : null,
            'meta'              => is_array($definition['meta'] ?? null) ? $definition['meta'] : [],
        ];
    }
}
