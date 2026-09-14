<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Freemius;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Freemius\FreemiusManager;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Unit tests for the Freemius bridge (shipped in both editions).
 *
 * The live product ID + public key are built in, so `isConfigured()` is true.
 * The tests use a plugin-file path whose sibling `freemius/` directory does NOT
 * exist (`/tmp/...`), so `boot()` cannot load the vendored SDK and stays dormant
 * — exercising the bridge logic without booting the real (WordPress-dependent)
 * Freemius SDK in a unit test.
 */
final class FreemiusManagerTest extends veloomTestCase
{
    private FreemiusManager $manager;

    protected function tearDown(): void
    {
        unset($GLOBALS['__veloom_edition']);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Path with no sibling freemius/start.php → SDK load fails → dormant.
        $this->manager = new FreemiusManager('/tmp/veloom.php');
    }

    #[Test]
    public function isConfiguredIsTrueViaBuiltInDefaults(): void
    {
        $this->assertTrue(FreemiusManager::isConfigured());
        $this->assertSame('38183', FreemiusManager::productId());
        $this->assertStringStartsWith('pk_', FreemiusManager::publicKey());
    }

    #[Test]
    public function isPremiumEditionDefaultsToFalseWithoutConstant(): void
    {
        // VELOOM_EDITION is not defined in the test runtime → treated as Free.
        $this->assertFalse(FreemiusManager::isPremiumEdition());
    }

    #[Test]
    public function bootStaysDormantWhenSdkIsNotLoadable(): void
    {
        $this->manager->boot();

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
        $this->assertSame('', $this->manager->mapPlan('enterprise'));
        $this->assertSame('', $this->manager->mapPlan(''));
        $this->assertSame('', $this->manager->mapPlan('free'));
    }
}
