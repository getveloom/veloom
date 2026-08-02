<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Multilingual;

use TypeBlock\Multilingual\MultilingualProviderRegistry;
use TypeBlock\Multilingual\Providers\PolylangProvider;
use TypeBlock\Multilingual\Providers\WpmlProvider;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

final class MultilingualProviderRegistryTest extends TypeBlockTestCase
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
