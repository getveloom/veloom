<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Veloom\Settings\SettingsRepository;
use Veloom\Stubs\WordPressState;

/**
 * Base test case for all veloom unit tests.
 *
 * Provides:
 *   - WordPressState reset between tests (clean slate)
 *   - settings() helper to construct a SettingsRepository with test overrides
 */
abstract class veloomTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        WordPressState::reset();
    }

    protected function tearDown(): void
    {
        WordPressState::reset();
        parent::tearDown();
    }

    /**
     * Build a SettingsRepository pre-populated with the given option values.
     *
     * @param array<string, mixed> $settings
     */
    protected function settings(array $settings = []): SettingsRepository
    {
        if ($settings !== []) {
            WordPressState::$options[SettingsRepository::OPTION_NAME] = $settings;
        }

        return new SettingsRepository();
    }
}
