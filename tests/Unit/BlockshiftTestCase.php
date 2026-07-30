<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit;

use Blockshift\Settings\SettingsRepository;
use Blockshift\Stubs\WordPressState;
use PHPUnit\Framework\TestCase as PhpunitTestCase;

abstract class BlockshiftTestCase extends PhpunitTestCase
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
     * @param array<string, mixed> $overrides
     */
    protected function settings(array $overrides = []): SettingsRepository
    {
        $defaults = (new SettingsRepository())->defaults();
        update_option(SettingsRepository::OPTION_NAME, array_merge($defaults, $overrides));

        return new SettingsRepository();
    }
}
