<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\OpenAPI\Generator;
use WP_REST_Request;

final class OpenApiController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'openapi.json';

    public function __construct(
        \Blockshift\Settings\SettingsRepository $settings,
        \Blockshift\Cache\CacheManager $cache,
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

    public function get_item(WP_REST_Request $request)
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
