<?php

declare(strict_types=1);

namespace TypeBlock\Auth;

use TypeBlock\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;

/**
 * Validates that an incoming API request carries the required scope(s).
 *
 * Usage in a route permission_callback:
 *
 *   'permission_callback' => fn (WP_REST_Request $req) =>
 *       $this->scopeValidator->require($req, TokenScope::READ_POSTS),
 *
 * The validator reads the resolved scopes stored in the request attribute
 * `typeblock_token_scopes` by BearerTokenAuthenticator during authentication.
 * When scoped tokens are disabled (legacy mode) every authenticated request
 * is treated as if it carries the wildcard scope.
 */
final class TokenScopeValidator
{
    public const REQUEST_ATTR_SCOPES = 'typeblock_token_scopes';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Check that the request carries a specific required scope.
     * Returns true on success or a WP_Error with status 403 on failure.
     *
     * @param string|array<int, string> $required  One scope or any-of list.
     */
    public function require(WP_REST_Request $request, string|array $required): bool|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_scoped_tokens')) {
            // Legacy mode — authenticated = all access.
            return true;
        }

        // SV-2: empty required array means no restriction needed.
        $scopes = is_array($required) ? $required : [$required];
        if (empty($scopes)) {
            return true;
        }

        $granted = $this->resolveGrantedScopes($request);

        foreach ($scopes as $scope) {
            if (TokenScope::isGranted($scope, $granted)) {
                return true;
            }
        }

        return new \WP_Error(
            'typeblock_insufficient_scope',
            sprintf('Missing required scope: %s', implode(' | ', $scopes)),
            ['status' => 403]
        );
    }

    /**
     * @return array<int, string>
     */
    public function resolveGrantedScopes(WP_REST_Request $request): array
    {
        $scopes = $request->get_attributes()[self::REQUEST_ATTR_SCOPES] ?? null;

        if (is_array($scopes)) {
            return array_values(array_map('strval', $scopes));
        }

        // No scopes written to request — check global setting default.
        $default = $this->settings->get('default_token_scopes', []);

        if (is_array($default) && $default !== []) {
            return array_values(array_map('strval', $default));
        }

        // SV-1: Only fall back to wildcard when scoped tokens are DISABLED.
        // When scoped tokens are enabled and no scopes are set, return empty
        // array (deny) rather than wildcard (allow all) to prevent scope bypass.
        if ($this->settings->isEnabled('enable_scoped_tokens')) {
            return [];
        }

        // Legacy backwards-compatible wildcard.
        return [TokenScope::WILDCARD];
    }
}
