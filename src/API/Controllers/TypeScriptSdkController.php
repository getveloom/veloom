<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\OpenAPI\Generator;
use Blockshift\SDK\TypeScriptSdkGenerator;
use WP_REST_Request;
use WP_REST_Response;

final class TypeScriptSdkController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'sdk/typescript';

    public function __construct(
        \Blockshift\Settings\SettingsRepository $settings,
        \Blockshift\Cache\CacheManager $cache,
        private readonly Generator $openApiGenerator,
        private readonly TypeScriptSdkGenerator $sdkGenerator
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
                    'permission_callback' => $this->authenticator?->maybeRequire('typescript_sdk') ?? '__return_true',
                ],
            ]
        );
    }

    public function get_item(WP_REST_Request $request): WP_REST_Response|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_typescript_sdk')) {
            return $this->error('typescript_sdk_disabled', 'TypeScript SDK endpoint is disabled.', 404);
        }

        $payload = $this->cache->remember(
            'sdk',
            $this->requestParams($request),
            $this->ttl(),
            fn (): string => $this->sdkGenerator->generate($this->openApiGenerator->generate())
        );

        return new WP_REST_Response(
            (string) $payload,
            200,
            [
                'Content-Type' => 'application/typescript; charset=utf-8',
                'Content-Disposition' => 'inline; filename="blockshift-sdk.ts"',
            ]
        );
    }
}
