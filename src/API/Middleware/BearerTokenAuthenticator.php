<?php

declare(strict_types=1);

namespace Blockshift\API\Middleware;

use Blockshift\Auth\TokenManager;
use Blockshift\Helpers\ApiResponse;
use Blockshift\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;

final class BearerTokenAuthenticator
{
    public function __construct(
        private readonly TokenManager $tokenManager,
        private readonly SettingsRepository $settings
    ) {
    }

    public function maybeRequire(string $endpoint): callable
    {
        return function (WP_REST_Request $request) use ($endpoint): bool|WP_Error {
            $protected = $this->settings->get('protected_endpoints', []);
            $protected = is_array($protected) ? $protected : [];

            if (! $this->settings->isEnabled('enable_authentication') || ! in_array($endpoint, $protected, true)) {
                return true;
            }

            return $this->authenticate($request);
        };
    }

    public function authenticate(WP_REST_Request $request): bool|WP_Error
    {
        $header = (string) $request->get_header('authorization');

        if ($header === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
        }

        if (! preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
            return ApiResponse::error('missing_bearer_token', 'A valid bearer token is required.', 401);
        }

        $token = $this->tokenManager->validateToken(trim((string) $matches[1]));

        if ($token === null) {
            return ApiResponse::error('invalid_bearer_token', 'The provided bearer token is invalid.', 401);
        }

        return true;
    }
}
