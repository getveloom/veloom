<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\SEO;

use TypeBlock\SEO\Providers\AioSeoProvider;
use TypeBlock\SEO\Providers\RankMathSeoProvider;
use TypeBlock\SEO\Providers\SeoPressSeoProvider;
use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\SEO\SeoProviderRegistry;
use TypeBlock\Stubs\WordPressState;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

final class SeoProviderRegistryTest extends TypeBlockTestCase
{
    public function testReturnsNullWhenNoProviderMatchesThePost(): void
    {
        $registry = new SeoProviderRegistry([
            new YoastSeoProvider(),
            new RankMathSeoProvider(),
        ]);

        $post = $this->makePost(1);
        WordPressState::$postMeta[1] = [];

        self::assertNull($registry->extract($post));
    }

    public function testExtractsPayloadFromTheFirstMatchingProvider(): void
    {
        $registry = new SeoProviderRegistry([
            new YoastSeoProvider(),
            new AioSeoProvider(),
        ]);

        $post = $this->makePost(2);
        WordPressState::$postMeta[2] = [
            '_aioseo_title' => 'AIOSEO title',
            '_aioseo_description' => 'AIOSEO description',
            '_aioseo_og_title' => 'OG title',
            '_aioseo_og_description' => 'OG description',
            '_aioseo_og_image' => 'https://example.com/og.png',
        ];

        $payload = $registry->extract($post);

        self::assertNotNull($payload);
        self::assertSame('AIOSEO title', $payload['title']);
        self::assertSame('AIOSEO description', $payload['description']);
        self::assertSame('OG title', $payload['openGraph']['title']);
        self::assertSame('https://example.com/og.png', $payload['openGraph']['image']);
    }

    public function testRegistryReportsProviderKeysAndPriority(): void
    {
        $registry = new SeoProviderRegistry([
            new YoastSeoProvider(),
            new RankMathSeoProvider(),
            new AioSeoProvider(),
            new SeoPressSeoProvider(),
        ]);

        $keys = array_map(
            static fn ($provider): string => $provider->key(),
            $registry->all()
        );

        self::assertSame(['yoast', 'rankmath', 'aioseo', 'seopress'], $keys);
    }

    public function testRegisterAdditionalProvidersAtRuntime(): void
    {
        $registry = new SeoProviderRegistry([new YoastSeoProvider()]);
        $registry->add(new SeoPressSeoProvider());

        $keys = array_map(
            static fn ($provider): string => $provider->key(),
            $registry->all()
        );

        self::assertSame(['yoast', 'seopress'], $keys);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function makePost(int $id, array $data = []): \WP_Post
    {
        return new \WP_Post(array_merge(['ID' => $id, 'post_title' => 'Example'], $data));
    }
}
