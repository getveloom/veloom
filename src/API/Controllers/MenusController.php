<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Transformers\MenuTransformer;
use WP_REST_Request;

final class MenusController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'menus';

    public function __construct(
        \Blockshift\Settings\SettingsRepository $settings,
        \Blockshift\Cache\CacheManager $cache,
        private readonly MenuTransformer $transformer
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_items'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function get_items(WP_REST_Request $request)
    {
        if (! $this->settings->isEnabled('enable_menus')) {
            return $this->error('menus_disabled', 'Menus endpoint is disabled.', 404);
        }

        $payload = $this->cache->remember(
            'menus',
            $this->requestParams($request),
            $this->ttl(),
            function (): array {
                $locations = get_nav_menu_locations();
                $allowedLocations = $this->settings->get('exposed_menu_locations', []);
                $allowedLocations = is_array($allowedLocations) ? $allowedLocations : [];
                $result = [];

                foreach ($locations as $location => $menuId) {
                    if ($allowedLocations !== [] && ! in_array($location, $allowedLocations, true)) {
                        continue;
                    }

                    $items = wp_get_nav_menu_items((int) $menuId, ['update_post_term_cache' => false]);

                    $result[] = [
                        'location' => (string) $location,
                        'items' => $this->transformer->transform(is_array($items) ? $items : []),
                    ];
                }

                return [
                    'items' => $result,
                ];
            }
        );

        return $this->respond($payload);
    }
}
