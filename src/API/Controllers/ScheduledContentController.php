<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Editorial\ScheduledContentManager;
use TypeBlock\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Scheduled Content Controller — Phase 21.
 *
 * Endpoints:
 *   GET /content/scheduled  — upcoming scheduled posts with countdown and ISR hints
 */
final class ScheduledContentController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ScheduledContentManager $manager,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        register_rest_route($base, '/content/scheduled', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'index'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:drafts') ?? '__return_true',
            'args'                => [
                'post_type' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Comma-separated post type filter.',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 50,
                    'minimum'           => 1,
                    'maximum'           => 200,
                    'sanitize_callback' => 'absint',
                ],
            ],
        ]]);
    }

    /**
     * GET /content/scheduled
     *
     * Returns upcoming scheduled posts with:
     * - publish_at and seconds_until countdown
     * - revalidate_at and revalidate_paths for ISR-aware frontends
     */
    public function index(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType = (string) $request->get_param('post_type');
        $limit    = (int) $request->get_param('limit');

        $postTypes = $postType !== ''
            ? array_filter(array_map('trim', explode(',', $postType)))
            : [];

        // Short TTL — scheduled posts tick down every second.
        $cacheKey = 'editorial:scheduled:' . md5(implode(',', $postTypes) . ':' . $limit);
        $cached   = $this->cache->get($cacheKey, 'typeblock_editorial');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $result = $this->manager->upcoming(array_values($postTypes), $limit);

        $this->cache->set($cacheKey, $result, 30, 'typeblock_editorial', ['editorial:collection']);

        return $this->respond($result);
    }
}
