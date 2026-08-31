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
 * These tests deliberately run in the **unconfigured** state (the VELOOM_FS_*
 * constants are not defined in the test bootstrap), which mirrors production
 * before a Freemius account exists. In that state the integration must stay
 * fully dormant so the built-in licensing contract keeps working untouched.
 */
final class FreemiusManagerTest extends veloomTestCase
{
    private FreemiusManager $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = new FreemiusManager('/tmp/veloom-premium.php');
    }

    #[Test]
    public function isConfiguredIsFalseWithoutCredentials(): void
    {
        // VELOOM_FS_ID / VELOOM_FS_PUBLIC_KEY are not defined in the test env.
        $this->assertFalse(FreemiusManager::isConfigured());
    }

    #[Test]
    public function bootIsANoOpWhenUnconfigured(): void
    {
        $this->manager->boot();

        // No SDK instance, and — crucially — no premium-gate bridge registered,
        // so LicenseManager's built-in contract remains the sole decision path.
        $this->assertNull($this->manager->instance());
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
