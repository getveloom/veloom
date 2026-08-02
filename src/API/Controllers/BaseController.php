<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\API\Middleware\BearerTokenAuthenticator;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Helpers\ApiResponse;
use TypeBlock\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;

abstract class BaseController extends WP_REST_Controller
{
    protected ?BearerTokenAuthenticator $authenticator = null;

    public function __construct(
        protected readonly SettingsRepository $settings,
        protected readonly CacheManager $cache
    ) {
    }

    public function setAuthenticator(BearerTokenAuthenticator $authenticator): void
    {
        $this->authenticator = $authenticator;
    }

    /**
     * @return array<string, mixed>
     */
    protected function requestParams(WP_REST_Request $request): array
    {
        $params = $request->get_params();
        ksort($params);

        return $params;
    }

    protected function ttl(): int
    {
        return (int) $this->settings->get('cache_ttl', 300);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function respond(array $payload, int $status = 200): WP_REST_Response
    {
        return ApiResponse::success($payload, $status);
    }

    protected function error(string $code, string $message, int $status = 400): WP_Error
    {
        return ApiResponse::error($code, $message, $status);
    }
}
