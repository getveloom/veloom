<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Multilingual;

use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\Multilingual\Providers\PolylangProvider;
use Veloom\Multilingual\Providers\WpmlProvider;
use Veloom\Tests\Unit\VeloomTestCase;

final class MultilingualProviderRegistryTest extends VeloomTestCase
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
