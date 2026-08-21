<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Auth;

use TypeBlock\Auth\TokenScope;
use TypeBlock\Auth\TokenScopeValidator;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use WP_REST_Request;

/**
 * @covers \TypeBlock\Auth\TokenScopeValidator
 */
final class TokenScopeValidatorTest extends TypeBlockTestCase
{
    private function makeRequest(array $scopes): WP_REST_Request
    {
        $request = new WP_REST_Request('GET', '/typeblock/v1/posts');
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
        self::assertSame('typeblock_insufficient_scope', $result->get_error_code());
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

    public function testFallsBackToWildcardWhenNoScopesSetOnRequest(): void
    {
        $validator = $this->validator();
        $request   = new WP_REST_Request('GET', '/typeblock/v1/posts');
        // No scopes written to attributes — falls back to wildcard.

        self::assertTrue($validator->require($request, TokenScope::READ_POSTS));
    }
}
