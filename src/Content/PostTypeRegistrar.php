<?php

declare(strict_types=1);

namespace TypeBlock\Content;

use TypeBlock\Settings\SettingsRepository;

/**
 * Registers custom post types and taxonomies defined via the TypeBlock API.
 *
 * Definitions are stored in a WordPress option as JSON. This allows frontend
 * tooling to define content types without touching functions.php.
 *
 * Each definition follows the standard register_post_type() argument shape
 * with a few TypeBlock-specific additions:
 *   - `slug` (required)        — the post type key
 *   - `icon`                   — dashicons or base64 SVG
 *   - `restEnabled` (bool)     — include in TypeBlock REST API automatically
 *
 * Filter: `typeblock/post_type_definitions` — override or extend at runtime.
 */
final class PostTypeRegistrar
{
    private const OPTION_KEY = 'typeblock_custom_post_types';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Register all API-defined post types. Called on the `init` hook.
     */
    public function registerAll(): void
    {
        if (! $this->settings->isEnabled('enable_api_post_type_registration')) {
            return;
        }

        $definitions = $this->loadDefinitions();

        foreach ($definitions as $definition) {
            $this->registerOne($definition);
        }
    }

    /**
     * Store a new post type definition.
     *
     * @param array<string, mixed> $definition
     */
    public function save(array $definition): bool
    {
        $slug = (string) ($definition['slug'] ?? '');

        if ($slug === '' || ! preg_match('/^[a-z0-9_-]{1,20}$/', $slug)) {
            return false;
        }

        $definitions = $this->loadDefinitions();

        // Replace if already exists.
        $replaced = false;
        foreach ($definitions as $i => $existing) {
            if (($existing['slug'] ?? '') === $slug) {
                $definitions[$i] = $definition;
                $replaced = true;
                break;
            }
        }

        if (! $replaced) {
            $definitions[] = $definition;
        }

        update_option(self::OPTION_KEY, $definitions, false);
        return true;
    }

    /**
     * Delete a post type definition by slug.
     */
    public function delete(string $slug): bool
    {
        $definitions = $this->loadDefinitions();
        $filtered    = array_values(array_filter(
            $definitions,
            static fn (array $d): bool => ($d['slug'] ?? '') !== $slug
        ));

        update_option(self::OPTION_KEY, $filtered, false);
        return count($filtered) < count($definitions);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function loadDefinitions(): array
    {
        $raw      = get_option(self::OPTION_KEY, []);
        $filtered = apply_filters('typeblock/post_type_definitions', is_array($raw) ? $raw : []);
        return is_array($filtered) ? $filtered : [];
    }

    /** @param array<string, mixed> $definition */
    private function registerOne(array $definition): void
    {
        $slug = (string) ($definition['slug'] ?? '');

        if ($slug === '' || post_type_exists($slug)) {
            return;
        }

        $args = [
            'public'       => (bool) ($definition['public']       ?? true),
            'show_ui'      => (bool) ($definition['showUi']       ?? true),
            'show_in_rest' => (bool) ($definition['showInRest']   ?? true),
            'has_archive'  => (bool) ($definition['hasArchive']   ?? false),
            'hierarchical' => (bool) ($definition['hierarchical'] ?? false),
            'menu_icon'    => (string) ($definition['icon']       ?? 'dashicons-admin-post'),
            'supports'     => (array) ($definition['supports']    ?? ['title', 'editor', 'thumbnail']),
            'labels'       => $this->buildLabels($definition),
        ];

        register_post_type($slug, $args);
    }

    /**
     * @param  array<string, mixed> $definition
     * @return array<string, string>
     */
    private function buildLabels(array $definition): array
    {
        $name     = (string) ($definition['name']     ?? ucfirst((string) ($definition['slug'] ?? '')));
        $singular = (string) ($definition['singular'] ?? $name);

        return [
            'name'          => $name,
            'singular_name' => $singular,
            'add_new_item'  => 'Add New ' . $singular,
            'edit_item'     => 'Edit ' . $singular,
            'view_item'     => 'View ' . $singular,
            'search_items'  => 'Search ' . $name,
            'not_found'     => 'No ' . strtolower($name) . ' found.',
        ];
    }
}
