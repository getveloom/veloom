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
 * For testing, VELOOM_VERSION is mocked to "1.5.0" in the test setup
 * (since it's not defined in the test runtime).
 */
final class VeloomCompatibilityStandardTest extends veloomTestCase
{
    private VeloomCompatibilityStandard $standard;

    protected function setUp(): void
    {
        parent::setUp();
        // Mock VELOOM_VERSION for tests (the default fallback in checkCompatibility is 1.0.0-beta.1,
        // but we override it here to 1.5.0 for clearer test semantics).
        if (! defined('VELOOM_VERSION')) {
            define('VELOOM_VERSION', '1.5.0');
        }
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
        // Current is 1.5.0; require >= 9.0.0 → incompatible.
        $result = $this->standard->checkCompatibility(['min_veloom' => '9.0.0']);
        $this->assertFalse($result['compatible']);
        $this->assertStringContainsString('9.0.0', $result['reason']);
    }

    #[Test]
    public function incompatibleWhenMaxVersionTooLow(): void
    {
        // Current is 1.5.0; require <= 1.0.0 → incompatible (1.5.0 > 1.0.0).
        $result = $this->standard->checkCompatibility(['max_veloom' => '1.0.0']);
        $this->assertFalse($result['compatible']);
        $this->assertStringContainsString('1.0.0', $result['reason']);
    }

    #[Test]
    public function compatibleWithinRange(): void
    {
        // Current is 1.5.0; range [1.0.0, 2.0.0] includes it.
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
