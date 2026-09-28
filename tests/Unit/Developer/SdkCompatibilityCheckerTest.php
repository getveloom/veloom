<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Developer;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Developer\SdkCompatibilityChecker;
use Veloom\OpenAPI\Generator;
use Veloom\OpenAPI\SchemaBuilder;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for SDK ↔ OpenAPI compatibility checking.
 *
 * Uses a real Generator (both Generator and SchemaBuilder are final and cheap)
 * so we compare against the actual live spec version.
 *
 * VELOOM_VERSION is defined in tests/bootstrap.php (≥ 1.1.0) so the spec
 * always has a non-zero minor, giving the tests room to construct an older
 * version without skipping.
 */
final class SdkCompatibilityCheckerTest extends veloomTestCase
{
    private SdkCompatibilityChecker $checker;
    private string $specVersion;

    protected function setUp(): void
    {
        parent::setUp();
        $settings          = $this->settings();
        $generator         = new Generator($settings, new SchemaBuilder());
        $this->specVersion = (string) ($generator->generate()['info']['version'] ?? '0.0.0');
        $this->checker     = new SdkCompatibilityChecker($generator, $settings);
    }

    private function specMajor(): int
    {
        return (int) explode('.', $this->specVersion)[0];
    }

    #[Test]
    public function noVersionReturnsSpecVersionWithNullCompatible(): void
    {
        $r = $this->checker->check('');
        $this->assertNull($r['compatible']);
        $this->assertSame($this->specVersion, $r['spec_version']);
        $this->assertSame([], $r['breaking_changes']);
    }

    #[Test]
    public function majorVersionMismatchIsIncompatible(): void
    {
        $bogusMajor = ($this->specMajor() + 99) . '.0.0';
        $r = $this->checker->check($bogusMajor);

        $this->assertFalse($r['compatible']);
        $this->assertNotEmpty($r['breaking_changes']);
        $this->assertSame('major_version_mismatch', $r['breaking_changes'][0]['type']);
    }

    #[Test]
    public function sameVersionIsCompatible(): void
    {
        $r = $this->checker->check($this->specVersion);
        $this->assertTrue($r['compatible']);
        $this->assertSame([], $r['breaking_changes']);
    }

    #[Test]
    public function olderMinorWithoutSnapshotReturnsUnknownState(): void
    {
        $parts = array_map('intval', explode('.', $this->specVersion . '.0.0'));
        $older = $parts[0] . '.0.0';

        $r = $this->checker->check($older);

        // No snapshot stored → informational "no_snapshot" → compatible is null (unknown).
        $this->assertNull($r['compatible']);
        $this->assertNotEmpty($r['breaking_changes']);
        $this->assertSame('no_snapshot', $r['breaking_changes'][0]['type']);
    }

    #[Test]
    public function detectsRemovedPathAgainstStoredSnapshot(): void
    {
        $parts = array_map('intval', explode('.', $this->specVersion . '.0.0'));
        $older = $parts[0] . '.0.0';

        // Seed a snapshot for the older version that contains a path no longer present.
        $snapshotKey = 'veloom_openapi_snapshot_' . str_replace('.', '_', $older);
        WordPressState::$options[$snapshotKey] = [
            'paths' => ['/veloom/v1/__removed_endpoint__' => ['get' => []]],
        ];

        $r = $this->checker->check($older);

        $this->assertFalse($r['compatible']);
        $types = array_column($r['breaking_changes'], 'type');
        $this->assertContains('path_removed', $types);
    }
}
