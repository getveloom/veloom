<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\OpenAPI\Generator;
use WP_REST_Request;

final class OpenApiController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'openapi.json';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly Generator $generator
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
                    'callback' => [$this, 'get_item'],
                    'permission_callback' => $this->authenticator?->maybeRequire('openapi') ?? '__return_true',
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        if (! $this->settings->isEnabled('enable_openapi')) {
            return $this->error('openapi_disabled', 'OpenAPI endpoint is disabled.', 404);
        }

        $payload = $this->cache->remember(
            'openapi',
            $this->requestParams($request),
            $this->ttl(),
            fn (): array => $this->generator->generate()
        );

        return $this->respond($payload);
    }
}
