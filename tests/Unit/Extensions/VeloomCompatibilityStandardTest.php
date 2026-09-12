<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Extensions;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Extensions\VeloomCompatibilityStandard;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for veloom-extension.json compatibility checking + incompatible storage.
 *
 * VELOOM_VERSION is not defined in the test runtime, so checkCompatibility()
 * falls back to its internal default of "1.0.0-beta.1" — the version ranges below are
 * chosen relative to that.
 */
final class VeloomCompatibilityStandardTest extends veloomTestCase
{
    private VeloomCompatibilityStandard $standard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->standard = new VeloomCompatibilityStandard($this->settings());
    }

    #[Test]
    public function compatibleWhenNoVersionConstraints(): void
    {
        $result = $this->standard->checkCompatibility(['plugin_slug' => 'x', 'name' => 'X']);
        $this->assertTrue($result['compatible']);
        $this->assertSame('', $result['reason']);
    }

    #[Test]
    public function incompatibleWhenMinVersionTooHigh(): void
    {
        // Current fallback is 1.0.0-beta.1; require >= 9.0.0 → incompatible.
        $result = $this->standard->checkCompatibility(['min_veloom' => '9.0.0']);
        $this->assertFalse($result['compatible']);
        $this->assertStringContainsString('9.0.0', $result['reason']);
    }

    #[Test]
    public function incompatibleWhenMaxVersionTooLow(): void
    {
        // Current fallback is 1.0.0-beta.1; require <= 1.0.0 → incompatible.
        $result = $this->standard->checkCompatibility(['max_veloom' => '1.0.0']);
        $this->assertFalse($result['compatible']);
        $this->assertStringContainsString('1.0.0', $result['reason']);
    }

    #[Test]
    public function compatibleWithinRange(): void
    {
        $result = $this->standard->checkCompatibility([
            'min_veloom' => '1.0.0',
            'max_veloom' => '2.0.0',
        ]);
        $this->assertTrue($result['compatible']);
    }

    #[Test]
    public function getIncompatibleReadsStoredOption(): void
    {
        // Empty by default.
        $this->assertSame([], $this->standard->getIncompatible());

        // Seed the option the way auditAndNotify() would.
        $stored = ['bad-plugin' => ['manifest' => ['plugin_slug' => 'bad-plugin'], 'reason' => 'too old']];
        WordPressState::$options['veloom_incompatible_extensions'] = $stored;

        $this->assertSame($stored, $this->standard->getIncompatible());
    }

    #[Test]
    public function getIncompatibleReturnsEmptyArrayForNonArrayOption(): void
    {
        WordPressState::$options['veloom_incompatible_extensions'] = 'corrupt';
        $this->assertSame([], $this->standard->getIncompatible());
    }
}
