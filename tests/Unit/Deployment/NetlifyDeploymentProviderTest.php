<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Deployment;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Veloom\Deployment\Providers\NetlifyDeploymentProvider;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Unit tests for NetlifyDeploymentProvider.
 *
 * Covers:
 *   - name() / label() / isConfigured()
 *   - trigger() and triggerPreview() — success, failure, missing hook URL, SSRF block
 *   - status() — success (deploy-id, latest), missing credentials, invalid deploy ID
 *   - normaliseNetlifyState() mapping
 *   - BUG-4: deployId injection guard (path traversal prevention)
 *   - BUG-5: UTC ISO 8601 created_at (gmdate, not date)
 *
 * HTTP calls are intercepted by the WordPress stubs:
 *   - wp_remote_post captures hook URL posts in WordPressState::$remotePosts
 *   - wp_remote_get  uses WordPressState::$remoteGetResponses keyed by URL
 */
#[CoversClass(NetlifyDeploymentProvider::class)]
final class NetlifyDeploymentProviderTest extends veloomTestCase
{
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function provider(array $settings = []): NetlifyDeploymentProvider
    {
        $repo = $this->settings($settings);
        return new NetlifyDeploymentProvider($repo);
    }

    /** Return a public Netlify-style hook URL (safe for SSRF guard). */
    private const HOOK_URL = 'https://api.netlify.com/build_hooks/test-hook-id';

    /** Typical Netlify deploy record for API responses. */
    private function deployRecord(string $state = 'ready', ?string $id = 'deploy-abc123'): array
    {
        return [
            'id'           => $id,
            'state'        => $state,
            'deploy_ssl_url' => 'https://deploy-abc123--mysite.netlify.app',
            'created_at'   => '2026-09-14T10:00:00.000Z',
            'published_at' => '2026-09-14T10:01:30.000Z',
        ];
    }

    // ------------------------------------------------------------------
    // name() / label() / isConfigured()
    // ------------------------------------------------------------------

    public function testNameReturnsNetlify(): void
    {
        self::assertSame('netlify', $this->provider()->name());
    }

    public function testLabelReturnsNetlify(): void
    {
        self::assertSame('Netlify', $this->provider()->label());
    }

    public function testIsConfiguredReturnsFalseWhenHookUrlMissing(): void
    {
        self::assertFalse($this->provider()->isConfigured());
    }

    public function testIsConfiguredReturnsTrueWhenHookUrlSet(): void
    {
        self::assertTrue(
            $this->provider(['deploy_netlify_hook_url' => self::HOOK_URL])->isConfigured()
        );
    }

    // ------------------------------------------------------------------
    // trigger()
    // ------------------------------------------------------------------

    public function testTriggerReturnsFailureWhenHookUrlEmpty(): void
    {
        $result = $this->provider()->trigger();

        self::assertFalse($result['triggered']);
        self::assertStringContainsStringIgnoringCase('not configured', $result['message']);
    }

    public function testTriggerBlocksSsrfUrl(): void
    {
        // 127.0.0.1 is a loopback address — UrlSafetyGuard must block it.
        $result = $this->provider([
            'deploy_netlify_hook_url' => 'https://127.0.0.1/evil-hook',
        ])->trigger();

        self::assertFalse($result['triggered']);
        self::assertStringContainsStringIgnoringCase('blocked', $result['message']);
    }

    public function testTriggerBlocksPrivateIpHookUrl(): void
    {
        $result = $this->provider([
            'deploy_netlify_hook_url' => 'http://192.168.1.1/hook',
        ])->trigger();

        self::assertFalse($result['triggered']);
        self::assertStringContainsStringIgnoringCase('blocked', $result['message']);
    }

    public function testTriggerReturnsTrueOnHttp200(): void
    {
        // The wp_remote_post stub returns HTTP 200 by default for any URL not
        // keyed in remotePosts — that's sufficient for a success case.
        $result = $this->provider([
            'deploy_netlify_hook_url' => self::HOOK_URL,
        ])->trigger();

        self::assertTrue($result['triggered']);
        self::assertStringContainsStringIgnoringCase('triggered', $result['message']);
    }

    public function testTriggerReturnsFalseOnNon200(): void
    {
        // Seed a 422 response for the hook URL via the remotePosts keyed-response path.
        WordPressState::$remotePosts[self::HOOK_URL] = ['code' => 422, 'error' => null, 'body' => ''];

        $result = $this->provider([
            'deploy_netlify_hook_url' => self::HOOK_URL,
        ])->trigger();

        self::assertFalse($result['triggered']);
        self::assertStringContainsString('422', $result['message']);
    }

    public function testTriggerReturnsFalseOnWpError(): void
    {
        // Seed an HTTP error for this URL.
        WordPressState::$remotePosts[self::HOOK_URL] = ['code' => 0, 'error' => 'cURL error 6: Could not resolve host'];

        $result = $this->provider([
            'deploy_netlify_hook_url' => self::HOOK_URL,
        ])->trigger();

        self::assertFalse($result['triggered']);
        self::assertStringContainsStringIgnoringCase('error', $result['message']);
    }

    public function testTriggerReturnsDeployIdFromResponseBody(): void
    {
        WordPressState::$remotePosts[self::HOOK_URL] = [
            'code'  => 200,
            'body'  => json_encode(['id' => 'deploy-xyz-999']),
            'error' => null,
        ];

        $result = $this->provider([
            'deploy_netlify_hook_url' => self::HOOK_URL,
        ])->trigger();

        self::assertTrue($result['triggered']);
        self::assertSame('deploy-xyz-999', $result['deploy_id']);
    }

    public function testTriggerReturnsNullDeployIdWhenBodyHasNoId(): void
    {
        WordPressState::$remotePosts[self::HOOK_URL] = [
            'code'  => 200,
            'body'  => '{}',
            'error' => null,
        ];

        $result = $this->provider([
            'deploy_netlify_hook_url' => self::HOOK_URL,
        ])->trigger();

        self::assertTrue($result['triggered']);
        self::assertNull($result['deploy_id']);
    }

    // ------------------------------------------------------------------
    // triggerPreview()
    // ------------------------------------------------------------------

    public function testTriggerPreviewReturnsSameTriggeredFlag(): void
    {
        $result = $this->provider([
            'deploy_netlify_hook_url' => self::HOOK_URL,
        ])->triggerPreview();

        self::assertTrue($result['triggered']);
        self::assertArrayHasKey('preview_url', $result);
        // Netlify returns the preview URL asynchronously — must be null here.
        self::assertNull($result['preview_url']);
    }

    public function testTriggerPreviewReturnsFalseWhenNotConfigured(): void
    {
        $result = $this->provider()->triggerPreview();

        self::assertFalse($result['triggered']);
    }

    // ------------------------------------------------------------------
    // status() — missing credentials
    // ------------------------------------------------------------------

    public function testStatusReturnsUnknownWhenCredentialsMissing(): void
    {
        $result = $this->provider()->status();

        self::assertSame('unknown', $result['state']);
        self::assertNull($result['url']);
        self::assertNull($result['deploy_id']);
    }

    public function testStatusReturnsUnknownWhenOnlyTokenSet(): void
    {
        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_abc',
            // site_id missing
        ])->status();

        self::assertSame('unknown', $result['state']);
    }

    public function testStatusReturnsUnknownWhenOnlySiteIdSet(): void
    {
        $result = $this->provider([
            'deploy_netlify_site_id' => 'site-123',
            // api_token missing
        ])->status();

        self::assertSame('unknown', $result['state']);
    }

    // ------------------------------------------------------------------
    // status() — BUG-4: deployId injection guard
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: string}>
     */
    public static function maliciousDeployIdProvider(): array
    {
        return [
            'path traversal'   => ['../etc/passwd'],
            'query injection'  => ['abc?evil=1'],
            'slash in id'      => ['abc/xyz'],
            'null byte'        => ["abc\x00"],
            'space in id'      => ['abc xyz'],
            'angle brackets'   => ['<script>'],
            'semicolon'        => ['abc;id'],
        ];
    }

    #[DataProvider('maliciousDeployIdProvider')]
    public function testStatusRejectsInvalidDeployId(string $badId): void
    {
        // Credentials present but deploy ID is malicious — must return unknown.
        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => 'site-123',
        ])->status($badId);

        self::assertSame('unknown', $result['state'], "DeployId '{$badId}' must be rejected.");
        // Must not have issued any HTTP call.
        self::assertEmpty(WordPressState::$remoteGetLog, 'No HTTP call should be made for an invalid deploy ID.');
    }

    public function testStatusAcceptsAlphanumericDeployId(): void
    {
        $deployId = 'deploy-abc123_XYZ-456';
        $apiUrl   = 'https://api.netlify.com/api/v1/deploys/' . rawurlencode($deployId);

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode($this->deployRecord('ready', $deployId)),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => 'site-123',
        ])->status($deployId);

        self::assertSame('ready', $result['state']);
        self::assertSame($deployId, $result['deploy_id']);
    }

    // ------------------------------------------------------------------
    // status() — BUG-5: UTC ISO 8601 created_at
    // ------------------------------------------------------------------

    public function testStatusCreatedAtIsUtcIso8601(): void
    {
        $siteId = 'site-utc-test';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([$this->deployRecord('ready')]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertNotNull($result['created_at'], 'created_at must not be null for a known deploy.');
        // gmdate('c') format: 2026-09-14T10:00:00+00:00
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/',
            $result['created_at'],
            'created_at must be UTC ISO 8601 (BUG-5 fix: gmdate not date).'
        );
    }

    public function testStatusCreatedAtIsNullWhenDeployHasNoCreatedAt(): void
    {
        $siteId = 'site-no-date';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        $record = $this->deployRecord('ready');
        unset($record['created_at']);

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([$record]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertNull($result['created_at']);
    }

    // ------------------------------------------------------------------
    // status() — duration_ms computed correctly
    // ------------------------------------------------------------------

    public function testStatusDurationMsComputedFromCreatedAndPublished(): void
    {
        $siteId = 'site-duration';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        // 2026-09-14T10:00:00Z → 10:01:30Z = 90 seconds = 90 000 ms
        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([$this->deployRecord('ready')]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertSame(90_000, $result['duration_ms']);
    }

    public function testStatusDurationMsIsNullWhenPublishedBeforeCreated(): void
    {
        $siteId = 'site-bad-order';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([[
                'id'           => 'bad',
                'state'        => 'ready',
                // published_at before created_at — should produce null duration
                'created_at'   => '2026-09-14T10:01:30.000Z',
                'published_at' => '2026-09-14T10:00:00.000Z',
            ]]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertNull($result['duration_ms']);
    }

    // ------------------------------------------------------------------
    // status() — WP_Error on HTTP failure
    // ------------------------------------------------------------------

    public function testStatusReturnsUnknownOnHttpError(): void
    {
        $siteId = 'site-net-error';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'error' => 'cURL error 6: Could not resolve host',
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertSame('unknown', $result['state']);
    }

    // ------------------------------------------------------------------
    // normaliseNetlifyState() — state mapping
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function stateNormalisationProvider(): array
    {
        return [
            'enqueued → building'    => ['enqueued',   'building'],
            'building → building'    => ['building',   'building'],
            'uploading → building'   => ['uploading',  'building'],
            'processing → building'  => ['processing', 'building'],
            'ready → ready'          => ['ready',      'ready'],
            'error → error'          => ['error',      'error'],
            'cancelled → cancelled'  => ['cancelled',  'cancelled'],
            'unknown state → unknown' => ['foobar',    'unknown'],
            'empty → unknown'        => ['',           'unknown'],
        ];
    }

    #[DataProvider('stateNormalisationProvider')]
    public function testStateNormalisation(string $netlifyState, string $expected): void
    {
        $siteId = 'site-state-' . md5($netlifyState);
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([[
                'id'    => 'deploy-state-test',
                'state' => $netlifyState,
            ]]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertSame($expected, $result['state']);
    }

    // ------------------------------------------------------------------
    // status() — URL from deploy_ssl_url falls back to url
    // ------------------------------------------------------------------

    public function testStatusPrefersDeploySslUrl(): void
    {
        $siteId = 'site-ssl-url';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([[
                'id'             => 'deploy-ssl',
                'state'          => 'ready',
                'deploy_ssl_url' => 'https://ssl.netlify.app',
                'url'            => 'https://plain.netlify.app',
            ]]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertSame('https://ssl.netlify.app', $result['url']);
    }

    public function testStatusFallsBackToUrlWhenNoSslUrl(): void
    {
        $siteId = 'site-plain-url';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([[
                'id'    => 'deploy-plain',
                'state' => 'ready',
                'url'   => 'https://plain.netlify.app',
            ]]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertSame('https://plain.netlify.app', $result['url']);
    }

    public function testStatusUrlIsNullWhenNeitherPresent(): void
    {
        $siteId = 'site-no-url';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([[
                'id'    => 'deploy-no-url',
                'state' => 'ready',
            ]]),
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertNull($result['url']);
    }

    // ------------------------------------------------------------------
    // status() — empty deploy list (no deploys yet)
    // ------------------------------------------------------------------

    public function testStatusHandlesEmptyDeployList(): void
    {
        $siteId = 'site-empty';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([]),  // empty array
        ];

        $result = $this->provider([
            'deploy_netlify_api_token' => 'tok_test',
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        self::assertSame('unknown', $result['state']);
    }

    // ------------------------------------------------------------------
    // HTTP Authorization header is sent with API token
    // ------------------------------------------------------------------

    public function testStatusSendsAuthorizationHeader(): void
    {
        $siteId = 'site-auth-header';
        $apiUrl = "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";
        $token  = 'my-secret-token-123';

        WordPressState::$remoteGetResponses[$apiUrl] = [
            'code' => 200,
            'body' => json_encode([$this->deployRecord()]),
        ];

        $this->provider([
            'deploy_netlify_api_token' => $token,
            'deploy_netlify_site_id'   => $siteId,
        ])->status();

        $log = WordPressState::$remoteGetLog;
        self::assertNotEmpty($log, 'wp_remote_get must have been called.');

        $args = $log[0][1];
        self::assertArrayHasKey('headers', $args);
        self::assertSame("Bearer {$token}", $args['headers']['Authorization']);
    }
}
