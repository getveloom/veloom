<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Auth;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Auth\MultiTenantManager;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for multi-tenant (Multisite) namespace isolation.
 *
 * Two paths matter for security:
 *   - single-site / isolation OFF → everything is a transparent no-op
 *   - Multisite + isolation ON on a sub-site → keys, buckets, namespaces, and
 *     token ownership are scoped per site so tenants cannot bleed into each other
 *
 * is_multisite() / get_current_blog_id() are driven by the $GLOBALS flags the
 * test stubs read (see tests/Stubs/wordpress.php).
 */
final class MultiTenantManagerTest extends veloomTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['__veloom_is_multisite'], $GLOBALS['__veloom_current_blog_id']);
        parent::tearDown();
    }

    private function manager(array $settings = []): MultiTenantManager
    {
        return new MultiTenantManager($this->settings($settings));
    }

    private function enableMultisite(int $blogId): void
    {
        $GLOBALS['__veloom_is_multisite'] = true;
        $GLOBALS['__veloom_current_blog_id'] = $blogId;
    }

    // ------------------------------------------------------------------
    // Single-site / disabled → no-op
    // ------------------------------------------------------------------

    #[Test]
    public function inactiveWhenNotMultisite(): void
    {
        $m = $this->manager(['enable_multisite_isolation' => 1]); // setting on, but not multisite
        $this->assertFalse($m->isMultiTenantActive());
        $this->assertSame(1, $m->currentSiteId());
    }

    #[Test]
    public function inactiveWhenSettingDisabledEvenOnMultisite(): void
    {
        $this->enableMultisite(3);
        $m = $this->manager(['enable_multisite_isolation' => 0]);
        $this->assertFalse($m->isMultiTenantActive());
        $this->assertSame(1, $m->currentSiteId());
    }

    #[Test]
    public function noOpHelpersWhenInactive(): void
    {
        $m = $this->manager();
        $this->assertSame('veloom_license', $m->namespaceKey('veloom_license'));
        $this->assertSame('posts:item:5', $m->namespaceBucket('posts:item:5'));
        $this->assertSame('veloom/v1', $m->restNamespace());
        $this->assertTrue($m->tokenBelongsToCurrentSite(['site_id' => 99])); // all tokens valid when off
        $this->assertSame([], $m->networkSitesSummary());
    }

    // ------------------------------------------------------------------
    // Multisite active on the main site (id 1) → still unprefixed
    // ------------------------------------------------------------------

    #[Test]
    public function mainSiteKeepsBaseNamespace(): void
    {
        $this->enableMultisite(1);
        $m = $this->manager(['enable_multisite_isolation' => 1]);

        $this->assertTrue($m->isMultiTenantActive());
        $this->assertSame(1, $m->currentSiteId());
        $this->assertSame('veloom_license', $m->namespaceKey('veloom_license'));
        $this->assertSame('veloom/v1', $m->restNamespace());
    }

    // ------------------------------------------------------------------
    // Multisite active on a sub-site → everything scoped
    // ------------------------------------------------------------------

    #[Test]
    public function subSiteNamespacesOptionKeys(): void
    {
        $this->enableMultisite(4);
        $m = $this->manager(['enable_multisite_isolation' => 1]);

        $this->assertTrue($m->isMultiTenantActive());
        $this->assertSame(4, $m->currentSiteId());
        $this->assertSame('site4_veloom_license', $m->namespaceKey('veloom_license'));
    }

    #[Test]
    public function subSiteNamespacesRateLimitBuckets(): void
    {
        $this->enableMultisite(7);
        $m = $this->manager(['enable_multisite_isolation' => 1]);

        $this->assertSame('site:7:anon:1.2.3.4', $m->namespaceBucket('anon:1.2.3.4'));
    }

    #[Test]
    public function subSiteGetsScopedRestNamespace(): void
    {
        $this->enableMultisite(4);
        $m = $this->manager(['enable_multisite_isolation' => 1]);

        $this->assertSame('veloom-4/v1', $m->restNamespace());
    }

    // ------------------------------------------------------------------
    // Token ownership (tenant isolation)
    // ------------------------------------------------------------------

    #[Test]
    public function tokenFromAnotherSiteIsRejected(): void
    {
        $this->enableMultisite(4);
        $m = $this->manager(['enable_multisite_isolation' => 1]);

        $this->assertTrue($m->tokenBelongsToCurrentSite(['site_id' => 4]));
        $this->assertFalse($m->tokenBelongsToCurrentSite(['site_id' => 5]));
        // Missing site_id defaults to site 1 → not the current sub-site (4).
        $this->assertFalse($m->tokenBelongsToCurrentSite([]));
    }

    #[Test]
    public function currentSiteIdIsMemoized(): void
    {
        $this->enableMultisite(6);
        $m = $this->manager(['enable_multisite_isolation' => 1]);

        $this->assertSame(6, $m->currentSiteId());
        // BUG-11 FIX: currentSiteId() does NOT cache — it calls get_current_blog_id()
        // every time so switch_to_blog() / restore_current_blog() work correctly.
        $GLOBALS['__veloom_current_blog_id'] = 9;
        $this->assertSame(9, $m->currentSiteId()); // Returns new value, not cached
    }
}
