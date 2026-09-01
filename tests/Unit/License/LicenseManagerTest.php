<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\License;

use PHPUnit\Framework\Attributes\Test;
use Veloom\License\LicenseManager;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Unit tests for the client-side LicenseManager.
 *
 * The HTTP layer is stubbed via WordPressState::$remotePosts, keyed by the
 * full request URL. Each canned response is an array of the shape
 * ['code' => int, 'body' => string, 'error' => ?string] consumed by the
 * wp_remote_post() stub in tests/Stubs/wordpress.php.
 */
final class LicenseManagerTest extends veloomTestCase
{
    private const ACTIVATE_URL   = 'https://veloom.co/api/licenses/activate';
    private const VALIDATE_URL   = 'https://veloom.co/api/licenses/validate';
    private const DEACTIVATE_URL = 'https://veloom.co/api/licenses/deactivate';

    private LicenseManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = new LicenseManager();
    }

    /**
     * Queue a canned HTTP response for a given endpoint URL.
     *
     * @param array<string, mixed> $body
     */
    private function stubResponse(string $url, array $body, int $code = 200): void
    {
        WordPressState::$remotePosts[$url] = [
            'code'  => $code,
            'body'  => (string) json_encode($body),
            'error' => null,
        ];
    }

    private function stubTransportError(string $url, string $message = 'timeout'): void
    {
        WordPressState::$remotePosts[$url] = [
            'code'  => 0,
            'body'  => '',
            'error' => $message,
        ];
    }

    // ------------------------------------------------------------------
    // activate()
    // ------------------------------------------------------------------

    #[Test]
    public function activateStoresKeyAndStatusOnSuccess(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, [
            'valid'               => true,
            'plan'                => 'solo',
            'message'             => 'License activated.',
            'expires_at'          => '2027-09-01',
            'activations_used'    => 1,
            'activations_allowed' => 1,
        ]);

        $result = $this->manager->activate('MY-LICENSE-KEY');

        $this->assertTrue($result['success']);
        $this->assertNotSame('', (string) (WordPressState::$options[LicenseManager::OPTION_KEY] ?? ''));
        $this->assertSame('MY-LICENSE-KEY', $this->manager->getLicenseKey());
        $this->assertTrue($this->manager->isPremiumActive());
    }

    #[Test]
    public function activateSchedulesDailyCronOnSuccess(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);

        $this->manager->activate('KEY');

        $this->assertContains(LicenseManager::CRON_HOOK, WordPressState::$cron);
    }

    #[Test]
    public function activateEmptyKeyFailsWithoutHttpCall(): void
    {
        $result = $this->manager->activate('   ');

        $this->assertFalse($result['success']);
        $this->assertArrayNotHasKey(LicenseManager::OPTION_KEY, WordPressState::$options);
        $this->assertSame([], WordPressState::$remotePosts);
    }

    #[Test]
    public function activateInvalidKeyReturnsServerMessageAndStoresNothing(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, [
            'valid'   => false,
            'plan'    => '',
            'message' => 'This license key has reached its activation limit.',
        ]);

        $result = $this->manager->activate('BAD-KEY');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('activation limit', $result['message']);
        $this->assertArrayNotHasKey(LicenseManager::OPTION_KEY, WordPressState::$options);
        $this->assertFalse($this->manager->isPremiumActive());
    }

    #[Test]
    public function activateTransportErrorReportsOfflineAndStoresNothing(): void
    {
        $this->stubTransportError(self::ACTIVATE_URL);

        $result = $this->manager->activate('KEY');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('connect', strtolower($result['message']));
        $this->assertArrayNotHasKey(LicenseManager::OPTION_KEY, WordPressState::$options);
    }

    #[Test]
    public function activateServerErrorIsTreatedAsOffline(): void
    {
        // 5xx must be treated as "offline" — cache/keys untouched.
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo'], 503);

        $result = $this->manager->activate('KEY');

        $this->assertFalse($result['success']);
        $this->assertArrayNotHasKey(LicenseManager::OPTION_KEY, WordPressState::$options);
    }

    // ------------------------------------------------------------------
    // isPremiumActive() allowlist
    // ------------------------------------------------------------------

    #[Test]
    public function isPremiumActiveTrueForKnownPlans(): void
    {
        foreach (['solo', 'studio', 'scale', 'lifetime', 'developer'] as $plan) {
            WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
                'valid'      => true,
                'plan'       => $plan,
                '_cached_at' => time(),
            ];

            $this->assertTrue(
                $this->manager->isPremiumActive(),
                "Plan '{$plan}' should grant premium access."
            );
        }
    }

    #[Test]
    public function isPremiumActiveFalseForUnknownOrInactivePlans(): void
    {
        foreach (['free', '', 'trial_expired', 'SOLO'] as $plan) {
            WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
                'valid'      => true,
                'plan'       => $plan,
                '_cached_at' => time(),
            ];

            $this->assertFalse(
                $this->manager->isPremiumActive(),
                "Plan '{$plan}' must NOT grant premium access."
            );
        }
    }

    #[Test]
    public function isPremiumActiveFalseWhenValidFlagIsFalse(): void
    {
        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => false,
            'plan'       => 'solo',
            '_cached_at' => time(),
        ];

        $this->assertFalse($this->manager->isPremiumActive());
    }

    #[Test]
    public function isPremiumActiveFalseWithNoStatus(): void
    {
        $this->assertFalse($this->manager->isPremiumActive());
    }

    #[Test]
    public function premiumPlanNamesFilterExtendsAllowlist(): void
    {
        WordPressState::$filters['veloom/premium_plan_names'][] =
            static fn (array $plans): array => array_merge($plans, ['enterprise']);

        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => true,
            'plan'       => 'enterprise',
            '_cached_at' => time(),
        ];

        $this->assertTrue($this->manager->isPremiumActive());
    }

    // ------------------------------------------------------------------
    // Provider bridge: veloom/premium_is_active
    // ------------------------------------------------------------------

    #[Test]
    public function premiumIsActiveFilterCanGrantAccessWithoutCachedStatus(): void
    {
        // No cached status at all — built-in contract would deny.
        WordPressState::$filters['veloom/premium_is_active'][] =
            static fn ($current) => true;

        $this->assertTrue($this->manager->isPremiumActive());
    }

    #[Test]
    public function premiumIsActiveFilterCanRevokeAccessDespiteValidCache(): void
    {
        // A valid cached pro license would normally grant access...
        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => true,
            'plan'       => 'solo',
            '_cached_at' => time(),
        ];
        // ...but the provider bridge returns false and must win.
        WordPressState::$filters['veloom/premium_is_active'][] =
            static fn ($current) => false;

        $this->assertFalse($this->manager->isPremiumActive());
    }

    #[Test]
    public function premiumIsActiveFilterNullDefersToBuiltInContract(): void
    {
        // Returning null (e.g. provider can't decide) must fall through to the
        // built-in cached-status contract, unchanged.
        WordPressState::$filters['veloom/premium_is_active'][] =
            static fn ($current) => $current; // stays null

        // Contract path: valid pro cache → active.
        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => true,
            'plan'       => 'solo',
            '_cached_at' => time(),
        ];
        $this->assertTrue($this->manager->isPremiumActive());

        // Contract path: no cache → inactive.
        unset(WordPressState::$options[LicenseManager::STATUS_OPTION_KEY]);
        $this->assertFalse($this->manager->isPremiumActive());
    }

    // ------------------------------------------------------------------
    // Cache TTL / stale-while-revalidate
    // ------------------------------------------------------------------

    #[Test]
    public function staleStatusStillGrantsAccessButSchedulesRecheck(): void
    {
        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => true,
            'plan'       => 'solo',
            '_cached_at' => time() - (DAY_IN_SECONDS + 100),
        ];

        $this->assertTrue($this->manager->isPremiumActive());
        $this->assertContains(LicenseManager::RECHECK_NOW_HOOK, WordPressState::$cron);
    }

    #[Test]
    public function staleStatusSchedulesRecheckOnlyOnce(): void
    {
        WordPressState::$options[LicenseManager::STATUS_OPTION_KEY] = [
            'valid'      => true,
            'plan'       => 'solo',
            '_cached_at' => time() - (DAY_IN_SECONDS + 100),
        ];

        $this->manager->isPremiumActive();
        $this->manager->isPremiumActive();

        $recheckCount = count(array_filter(
            WordPressState::$cron,
            static fn (string $h): bool => $h === LicenseManager::RECHECK_NOW_HOOK
        ));

        $this->assertSame(1, $recheckCount);
    }

    // ------------------------------------------------------------------
    // revalidate() — fast revocation
    // ------------------------------------------------------------------

    #[Test]
    public function revalidateDropsCacheImmediatelyWhenServerReportsInvalid(): void
    {
        // Arrange: an active, freshly cached license.
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);
        $this->manager->activate('KEY');
        $this->assertTrue($this->manager->isPremiumActive());

        // Act: server now reports the license as revoked.
        $this->stubResponse(self::VALIDATE_URL, [
            'valid'   => false,
            'plan'    => '',
            'message' => 'License revoked.',
        ]);
        $this->manager->revalidate();

        // Assert: access is denied at once, cache dropped (no 24 h stale window).
        $this->assertArrayNotHasKey(LicenseManager::STATUS_OPTION_KEY, WordPressState::$options);
        $this->assertFalse($this->manager->isPremiumActive());
    }

    #[Test]
    public function revalidateKeepsStaleCacheWhenServerIsOffline(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);
        $this->manager->activate('KEY');

        $this->stubTransportError(self::VALIDATE_URL);
        $this->manager->revalidate();

        // Offline → cache preserved, still active.
        $this->assertArrayHasKey(LicenseManager::STATUS_OPTION_KEY, WordPressState::$options);
        $this->assertTrue($this->manager->isPremiumActive());
    }

    #[Test]
    public function revalidateRefreshesCacheOnValidResponse(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);
        $this->manager->activate('KEY');

        $this->stubResponse(self::VALIDATE_URL, [
            'valid' => true,
            'plan'  => 'scale',
        ]);
        $this->manager->revalidate();

        $status = $this->manager->getStatus();
        $this->assertNotNull($status);
        $this->assertSame('scale', $status['plan']);
    }

    #[Test]
    public function revalidateWithoutStoredKeyDoesNothing(): void
    {
        $this->manager->revalidate();

        $this->assertSame([], WordPressState::$remotePosts);
        $this->assertArrayNotHasKey(LicenseManager::STATUS_OPTION_KEY, WordPressState::$options);
    }

    // ------------------------------------------------------------------
    // deactivate()
    // ------------------------------------------------------------------

    #[Test]
    public function deactivateClearsKeyStatusAndCron(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);
        $this->manager->activate('KEY');
        $this->stubResponse(self::DEACTIVATE_URL, ['valid' => false, 'message' => 'Deactivated.']);

        $result = $this->manager->deactivate();

        $this->assertTrue($result['success']);
        $this->assertArrayNotHasKey(LicenseManager::OPTION_KEY, WordPressState::$options);
        $this->assertArrayNotHasKey(LicenseManager::STATUS_OPTION_KEY, WordPressState::$options);
        $this->assertNotContains(LicenseManager::CRON_HOOK, WordPressState::$cron);
        $this->assertFalse($this->manager->isPremiumActive());
    }

    #[Test]
    public function deactivateSucceedsEvenWhenApiCallFails(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);
        $this->manager->activate('KEY');
        $this->stubTransportError(self::DEACTIVATE_URL);

        $result = $this->manager->deactivate();

        $this->assertTrue($result['success']);
        $this->assertArrayNotHasKey(LicenseManager::OPTION_KEY, WordPressState::$options);
    }

    // ------------------------------------------------------------------
    // encrypt()/decrypt() round-trip
    // ------------------------------------------------------------------

    #[Test]
    public function licenseKeyRoundTripsThroughObfuscation(): void
    {
        $this->stubResponse(self::ACTIVATE_URL, ['valid' => true, 'plan' => 'solo']);

        $this->manager->activate('VLM-1234-ABCD-6789');

        // Stored value must be obfuscated (not the raw key)...
        $stored = (string) WordPressState::$options[LicenseManager::OPTION_KEY];
        $this->assertNotSame('VLM-1234-ABCD-6789', $stored);
        // ...but decrypt back to the original.
        $this->assertSame('VLM-1234-ABCD-6789', $this->manager->getLicenseKey());
    }
}
