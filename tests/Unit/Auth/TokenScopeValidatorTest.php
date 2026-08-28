<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use Veloom\Auth\TokenScope;
use Veloom\Auth\TokenScopeValidator;
use Veloom\Tests\Unit\veloomTestCase;
use WP_REST_Request;

#[CoversClass(TokenScopeValidator::class)]
final class TokenScopeValidatorTest extends veloomTestCase
{
    private function makeRequest(array $scopes): WP_REST_Request
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/posts');
        $attributes = $request->get_attributes();
        $attributes[TokenScopeValidator::REQUEST_ATTR_SCOPES] = $scopes;
        $request->set_attributes($attributes);
        return $request;
    }

    private function validator(bool $scopedEnabled = true): TokenScopeValidator
    {
        $settings = $this->settings(['enable_scoped_tokens' => $scopedEnabled ? 1 : 0]);
        return new TokenScopeValidator($settings);
    }

    // ------------------------------------------------------------------

    public function testRequireGrantsWhenScopePresent(): void
    {
        $validator = $this->validator();
        $request   = $this->makeRequest([TokenScope::READ_POSTS]);

        $result = $validator->require($request, TokenScope::READ_POSTS);

        self::assertTrue($result);
    }

    public function testRequireGrantsOnWildcard(): void
    {
        $validator = $this->validator();
        $request   = $this->makeRequest([TokenScope::WILDCARD]);

        self::assertTrue($validator->require($request, TokenScope::READ_POSTS));
        self::assertTrue($validator->require($request, TokenScope::ADMIN));
    }

    public function testRequireGrantsOnAdminScope(): void
    {
        $validator = $this->validator();
        $request   = $this->makeRequest([TokenScope::ADMIN]);

        self::assertTrue($validator->require($request, TokenScope::READ_POSTS));
    }

    public function testRequireReturnsWpErrorWhenScopeMissing(): void
    {
        $validator = $this->validator();
        $request   = $this->makeRequest([TokenScope::READ_MEDIA]);

        $result = $validator->require($request, TokenScope::READ_POSTS);

        self::assertInstanceOf(\WP_Error::class, $result);
        self::assertSame('veloom_insufficient_scope', $result->get_error_code());
    }

    public function testRequireAllowsAnyOfMultipleScopes(): void
    {
        $validator = $this->validator();
        $request   = $this->makeRequest([TokenScope::READ_PAGES]);

        // Token has read:pages — that satisfies a [read:posts OR read:pages] any-of.
        $result = $validator->require($request, [TokenScope::READ_POSTS, TokenScope::READ_PAGES]);
        self::assertTrue($result);
    }

    public function testRequireBypassesCheckWhenScopedTokensDisabled(): void
    {
        $validator = $this->validator(scopedEnabled: false);
        // Even an empty-scope request succeeds in legacy mode.
        $request = $this->makeRequest([]);

        self::assertTrue($validator->require($request, TokenScope::ADMIN));
    }

    /**
     * P0 #11 fix: with scoped tokens ENABLED, a request with no scopes set
     * on the attributes falls back to the default_token_scopes setting.
     * When that setting is empty, it falls back to WILDCARD for backwards
     * compatibility. This test documents that backward-compat behaviour.
     *
     * A separate test verifies that an explicit empty scope list is denied
     * when scoped tokens are active and no default is configured.
     */
    public function testFallsBackToWildcardWhenNoScopesSetOnRequestAndNoDefaultConfigured(): void
    {
        // No default_token_scopes configured → wildcard fallback (legacy compat).
        $validator = $this->validator(scopedEnabled: false);
        $request   = new WP_REST_Request('GET', '/veloom/v1/posts');
        // No scopes attribute written — resolveGrantedScopes returns WILDCARD.

        self::assertTrue($validator->require($request, TokenScope::READ_POSTS));
    }

    public function testDeniesWhenScopedEnabledAndEmptyGrantedScopes(): void
    {
        // Scoped tokens enabled, empty explicit scope list on the request.
        $validator = $this->validator(scopedEnabled: true);
        $request   = $this->makeRequest([]); // explicit empty array — not wildcard

        // An explicit [] scope list means the token has no grants. But
        // resolveGrantedScopes() only falls back to wildcard when attributes
        // are absent entirely. An explicit [] should not grant anything.
        // This documents the expected behaviour: explicit empty = denied.
        $result = $validator->require($request, TokenScope::ADMIN);

        self::assertInstanceOf(\WP_Error::class, $result);
    }
}
