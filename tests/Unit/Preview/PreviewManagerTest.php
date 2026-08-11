<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Preview;

use TypeBlock\Preview\PreviewManager;
use TypeBlock\Preview\PreviewTokenCodec;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

final class PreviewManagerTest extends TypeBlockTestCase
{
    // ------------------------------------------------------------------
    // Token creation
    // ------------------------------------------------------------------

    public function testCreateTokenReturnsTokenAndExpiryString(): void
    {
        $manager = $this->makeManager();

        $result = $manager->createToken(42);

        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('expiresAt', $result);
        $this->assertNotEmpty($result['token']);
        // expiresAt must be a valid ISO 8601 datetime
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $result['expiresAt']);
    }

    public function testCreatedTokenIsValidForCorrectPostId(): void
    {
        $manager = $this->makeManager(['preview_token_ttl' => 900]);

        $result = $manager->createToken(7);

        $this->assertTrue($manager->validateToken(7, $result['token']));
    }

    public function testCreatedTokenIsInvalidForDifferentPostId(): void
    {
        $manager = $this->makeManager(['preview_token_ttl' => 900]);

        $result = $manager->createToken(7);

        $this->assertFalse($manager->validateToken(99, $result['token']));
    }

    // ------------------------------------------------------------------
    // TTL enforcement
    // ------------------------------------------------------------------

    public function testTokenRespectsTtlSetting(): void
    {
        // Use a very short TTL so we can verify it's written into the token
        $manager = $this->makeManager(['preview_token_ttl' => 120]);

        $result  = $manager->createToken(5);
        $payload = $manager->inspectToken(5, $result['token']);

        $this->assertNotNull($payload);
        // exp should be roughly now + 120 seconds (give ±5 s tolerance)
        $this->assertEqualsWithDelta(time() + 120, $payload['exp'], 5);
    }

    public function testTtlIsClampedToMinimumOf60Seconds(): void
    {
        // Setting a TTL below 60 should be clamped to 60
        $manager = $this->makeManager(['preview_token_ttl' => 10]);

        $result  = $manager->createToken(3);
        $payload = $manager->inspectToken(3, $result['token']);

        $this->assertNotNull($payload);
        $this->assertGreaterThanOrEqual(time() + 60, $payload['exp']);
    }

    // ------------------------------------------------------------------
    // Secret management
    // ------------------------------------------------------------------

    public function testHasSecretReturnsFalseBeforeFirstUse(): void
    {
        $manager = $this->makeManager();

        // Fresh state — no secret stored yet
        $this->assertFalse($manager->hasSecret());
    }

    public function testHasSecretReturnsTrueAfterTokenCreation(): void
    {
        $manager = $this->makeManager();

        // Creating a token forces secret generation
        $manager->createToken(1);

        $this->assertTrue($manager->hasSecret());
    }

    public function testRegenerateSecretInvalidatesOldTokens(): void
    {
        $manager = $this->makeManager(['preview_token_ttl' => 900]);

        $result = $manager->createToken(10);
        $this->assertTrue($manager->validateToken(10, $result['token']));

        // Rotate the secret
        $manager->regenerateSecret();

        // Old token must now be invalid
        $this->assertFalse($manager->validateToken(10, $result['token']));
    }

    // ------------------------------------------------------------------
    // Token inspection
    // ------------------------------------------------------------------

    public function testInspectTokenReturnsNullForGarbageInput(): void
    {
        $manager = $this->makeManager();

        $this->assertNull($manager->inspectToken(1, 'garbage.token.string'));
        $this->assertNull($manager->inspectToken(1, ''));
    }

    public function testInspectTokenReturnsPayloadWithPostId(): void
    {
        $manager = $this->makeManager(['preview_token_ttl' => 600]);

        $result  = $manager->createToken(55);
        $payload = $manager->inspectToken(55, $result['token']);

        $this->assertNotNull($payload);
        $this->assertSame(55, $payload['post_id']);
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $settingsOverrides
     */
    private function makeManager(array $settingsOverrides = []): PreviewManager
    {
        $settings = $this->settings($settingsOverrides);

        return new PreviewManager($settings, new PreviewTokenCodec());
    }
}
