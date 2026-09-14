<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use WP_REST_Request;

final class SiteController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'site';

    public function register_routes(): void
    {
        \register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_item'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        $payload = $this->cache->remember(
            'site',
            $this->requestParams($request),
            $this->ttl(),
            fn (): array => [
                'meta' => $this->meta(),
                'features' => $this->features(),
                'postTypes' => $this->postTypes(),
                'taxonomies' => $this->taxonomies(),
                'menuLocations' => $this->menuLocations(),
                'seoDefaults' => $this->seoDefaults(),
                'veloomVersion' => $this->veloomVersion(),
            ]
        );

        return $this->respond($payload);
    }

    /**
     * @return array<string, string>
     */
    private function meta(): array
    {
        return [
            'name' => (string) \get_bloginfo('name'),
            'description' => (string) \get_bloginfo('description'),
            'url' => (string) \home_url('/'),
            'language' => (string) \get_bloginfo('language'),
            'locale' => \function_exists('get_locale') ? (string) \get_locale() : '',
            'timezone' => \function_exists('wp_timezone_string') ? (string) \wp_timezone_string() : '',
            'dateFormat' => (string) \get_option('date_format', ''),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function features(): array
    {
        $settings = $this->settings;

        return [
            'site' => true,
            'posts' => $settings->isEnabled('enable_posts'),
            'pages' => $settings->isEnabled('enable_pages'),
            'users' => true,
            'customPostTypes' => $settings->isEnabled('enable_custom_post_types'),
            'taxonomies' => $settings->isEnabled('enable_taxonomies'),
            'menus' => $settings->isEnabled('enable_menus'),
            'seo' => $settings->isEnabled('enable_seo'),
            'acf' => $settings->isEnabled('enable_acf'),
            'metabox' => $settings->isEnabled('enable_metabox'),
            'cmb2' => $settings->isEnabled('enable_cmb2'),
            'carbonFields' => $settings->isEnabled('enable_carbon_fields'),
            'preview' => $settings->isEnabled('enable_preview'),
            'webhooks' => $settings->isEnabled('enable_webhooks'),
            'webhookLog' => $settings->isEnabled('enable_webhook_log'),
            'webhookDelivery' => $settings->isEnabled('enable_webhooks')
                && $settings->resolvedWebhookEndpoints() !== [],
            'openapi' => $settings->isEnabled('enable_openapi'),
            'typescriptSdk' => $settings->isEnabled('enable_typescript_sdk'),
            'authentication' => $settings->isEnabled('enable_authentication'),
            'cors' => $settings->isEnabled('enable_cors'),
            'anonymousRateLimit' => $settings->isEnabled('enable_anonymous_rate_limit'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function postTypes(): array
    {
        $postTypes = [];
        $selectedTypes = $this->settings->get('exposed_post_types', ['post']);
        $selectedTypes = is_array($selectedTypes) ? $selectedTypes : ['post'];
        $names = [];

        if ($this->settings->isEnabled('enable_posts')) {
            $names[] = 'post';
        }

        if ($this->settings->isEnabled('enable_pages')) {
            $names[] = 'page';
        }

        if ($this->settings->isEnabled('enable_custom_post_types')) {
            foreach ($selectedTypes as $selectedType) {
                $names[] = (string) $selectedType;
            }
        }

        foreach (array_values(array_unique($names)) as $name) {
            $postType = \get_post_type_object($name);

            if (! is_object($postType)) {
                continue;
            }

            $postTypes[] = [
                'name' => (string) ($postType->name ?? $name),
                'label' => (string) ($postType->label ?? $name),
                'restBase' => (string) ($postType->rest_base ?? ''),
                'hasArchive' => (bool) ($postType->has_archive ?? false),
                'hierarchical' => (bool) ($postType->hierarchical ?? false),
            ];
        }

        return $postTypes;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function taxonomies(): array
    {
        if (! $this->settings->isEnabled('enable_taxonomies')) {
            return [];
        }

        $selectedTaxonomies = $this->settings->get('exposed_taxonomies', []);
        $selectedTaxonomies = is_array($selectedTaxonomies) ? $selectedTaxonomies : [];
        $taxonomies = [];

        foreach ($selectedTaxonomies as $name) {
            $taxonomy = \get_taxonomy((string) $name);

            if (! is_object($taxonomy)) {
                continue;
            }

            $taxonomies[] = [
                'name' => (string) ($taxonomy->name ?? $name),
                'label' => (string) ($taxonomy->label ?? $name),
                'restBase' => (string) ($taxonomy->rest_base ?? ''),
                'objectTypes' => array_values(
                    array_map(
                        static fn (mixed $type): string => (string) $type,
                        is_array($taxonomy->object_type ?? null) ? $taxonomy->object_type : []
                    )
                ),
                'hierarchical' => (bool) ($taxonomy->hierarchical ?? false),
            ];
        }

        return $taxonomies;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function menuLocations(): array
    {
        if (! $this->settings->isEnabled('enable_menus')) {
            return [];
        }

        $allowedLocations = $this->settings->get('exposed_menu_locations', []);
        $allowedLocations = is_array($allowedLocations) ? $allowedLocations : [];
        $locations = [];

        foreach ($this->settings->availableMenuLocations() as $location => $label) {
            if ($allowedLocations !== [] && ! in_array($location, $allowedLocations, true)) {
                continue;
            }

            $locations[] = [
                'location' => (string) $location,
                'label' => (string) $label,
            ];
        }

        return $locations;
    }

    /**
     * @return array<string, string>
     */
    private function seoDefaults(): array
    {
        $siteIconId = (int) \get_option('site_icon', 0);

        return [
            'title' => (string) \get_bloginfo('name'),
            'description' => (string) \get_bloginfo('description'),
            'canonical' => (string) \home_url('/'),
            'openGraphImage' => $siteIconId > 0 && \function_exists('wp_get_attachment_image_url')
                ? (string) \wp_get_attachment_image_url($siteIconId, 'full')
                : '',
        ];
    }

    private function veloomVersion(): string
    {
        return \defined('VELOOM_VERSION') ? (string) VELOOM_VERSION : '1.0.0-beta.1';
    }
}
