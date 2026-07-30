<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Multilingual;

use Blockshift\Multilingual\MultilingualProviderRegistry;
use Blockshift\Multilingual\Providers\PolylangProvider;
use Blockshift\Multilingual\Providers\WpmlProvider;
use Blockshift\Tests\Unit\BlockshiftTestCase;

final class MultilingualProviderRegistryTest extends BlockshiftTestCase
{
    public function testFallbackWhenNoActiveProviders(): void
    {
        $registry = new MultilingualProviderRegistry(
            [
                new WpmlProvider(),
                new PolylangProvider(),
            ]
        );

        $this->assertFalse($registry->hasActiveProvider());
        $this->assertNull($registry->getActiveProvider());
        $this->assertEquals('en', $registry->getDefaultLanguage());
        $this->assertCount(1, $registry->getActiveLanguages());
        $this->assertEquals('en', $registry->getActiveLanguages()[0]['code']);
        $this->assertEquals([], $registry->getPostTranslations(123));
        $this->assertEquals('en', $registry->getPostLanguage(123));
    }
}
