<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Transformers\SEOTransformer;
use WP_REST_Request;

final class SeoController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'seo';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly SEOTransformer $transformer
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>\d+)',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_item'],
                    'permission_callback' => '__return_true',
                    'args' => [
                        'id' => [
                            'type' => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        if (! $this->settings->isEnabled('enable_seo')) {
            return $this->error('seo_disabled', 'SEO endpoint is disabled.', 404);
        }

        $id = (int) $request->get_param('id');
        $payload = $this->cache->remember(
            'seo',
            ['id' => $id],
            $this->ttl(),
            function () use ($id): array|\WP_Error {
                $seo = $this->transformer->transform($id);

                if ($seo === null) {
                    return $this->error('seo_not_found', 'The requested SEO record does not exist.', 404);
                }

                return $seo;
            }
        );

        return $payload instanceof \WP_Error ? $payload : $this->respond($payload);
    }
}
