<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\License;

use PHPUnit\Framework\Attributes\Test;
use Veloom\License\FreemiusManager;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Unit tests for the Freemius bridge.
 *
 * The live veloom product ID + public key are built in, so `isConfigured()` is
 * true. These tests use a plugin-file path whose sibling `freemius/` directory
 * does NOT exist (`/tmp/...`), so `boot()` cannot load the vendored SDK and stays
 * dormant — which is exactly how the built-in licensing contract must keep
 * working when the SDK is unavailable. This lets us exercise the bridge logic
 * without booting the real (WordPress-dependent) Freemius SDK in a unit test.
 */
final class FreemiusManagerTest extends veloomTestCase
{
    private FreemiusManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        // Path with no sibling freemius/start.php → SDK load fails → dormant.
        $this->manager = new FreemiusManager('/tmp/veloom-premium.php');
    }

    #[Test]
    public function isConfiguredIsTrueViaBuiltInDefaults(): void
    {
        // The live product ID + public key are built in, so no wp-config needed.
        $this->assertTrue(FreemiusManager::isConfigured());
        $this->assertSame('38183', FreemiusManager::productId());
        $this->assertStringStartsWith('pk_', FreemiusManager::publicKey());
    }

    #[Test]
    public function bootStaysDormantWhenSdkIsNotLoadable(): void
    {
        $this->manager->boot();

        // SDK not found at the test path → no instance, not active, and — crucially
        // — no premium-gate bridge registered, so LicenseManager's built-in
        // contract remains the sole decision path.
        $this->assertNull($this->manager->instance());
        $this->assertFalse($this->manager->isActive());
        $this->assertArrayNotHasKey('veloom/premium_is_active', WordPressState::$filters);
        $this->assertArrayNotHasKey('veloom/premium_plan_names', WordPressState::$filters);
    }

    #[Test]
    public function bootIsIdempotent(): void
    {
        $this->manager->boot();
        $this->manager->boot();

        $this->assertNull($this->manager->instance());
    }

    #[Test]
    public function decideActiveDefersWhenNoSdkInstance(): void
    {
        // With no booted SDK, the bridge must return null (defer to contract),
        // never a hard false that would lock out a validly-licensed customer.
        $this->assertNull($this->manager->decideActive());
    }

    #[Test]
    public function planSlugIsEmptyWithoutSdk(): void
    {
        $this->assertSame('', $this->manager->planSlug());
    }

    #[Test]
    public function mapPlanMapsKnownFreemiusPlansToAllowlistSlugs(): void
    {
        $this->assertSame('solo', $this->manager->mapPlan('solo'));
        $this->assertSame('studio', $this->manager->mapPlan('studio'));
        $this->assertSame('scale', $this->manager->mapPlan('scale'));
        $this->assertSame('lifetime', $this->manager->mapPlan('lifetime'));
        $this->assertSame('developer', $this->manager->mapPlan('developer'));
    }

    #[Test]
    public function mapPlanIsCaseInsensitiveAndTrims(): void
    {
        $this->assertSame('solo', $this->manager->mapPlan('SOLO'));
        $this->assertSame('scale', $this->manager->mapPlan('  Scale  '));
    }

    #[Test]
    public function mapPlanReturnsEmptyForUnknownPlans(): void
    {
        // Unknown plans must NOT silently grant access.
        $this->assertSame('', $this->manager->mapPlan('enterprise'));
        $this->assertSame('', $this->manager->mapPlan(''));
        $this->assertSame('', $this->manager->mapPlan('free'));
    }
}
