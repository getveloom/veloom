<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Transformers;

use Veloom\SEO\Providers\AioSeoProvider;
use Veloom\SEO\Providers\RankMathSeoProvider;
use Veloom\SEO\Providers\YoastSeoProvider;
use Veloom\SEO\SeoProviderRegistry;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\VeloomTestCase;
use Veloom\Transformers\SEOTransformer;

final class SEOTransformerTest extends VeloomTestCase
{
    public function testReturnsNullWhenSeoIsDisabled(): void
    {
        $settings = $this->settings(['enable_seo' => 0]);
        $registry = new SeoProviderRegistry([new YoastSeoProvider()]);
        $transformer = new SEOTransformer($settings, $registry);

        self::assertNull($transformer->transform(1));
    }

    public function testReturnsProviderPayloadWhenAvailable(): void
    {
        $settings = $this->settings(['enable_seo' => 1]);
        $registry = new SeoProviderRegistry([
            new YoastSeoProvider(),
            new AioSeoProvider(),
        ]);

        $post = new \WP_Post(['ID' => 5, 'post_title' => 'Post', 'post_excerpt' => 'Excerpt']);
        WordPressState::$postMeta[5] = [
            '_aioseo_title' => 'AIOSEO title',
        ];

        $transformer = new SEOTransformer($settings, $registry);
        $payload = $transformer->transform($post);

        self::assertNotNull($payload);
        self::assertSame('aioseo', $payload['provider']);
        self::assertSame('AIOSEO title', $payload['title']);
        self::assertSame('Excerpt', $payload['description']);
        self::assertSame('AIOSEO title', $payload['openGraph']['title']);
    }

    public function testFallsBackToPostTitleAndExcerptWhenNoProviderMatches(): void
    {
        $settings = $this->settings(['enable_seo' => 1]);
        $registry = new SeoProviderRegistry([new RankMathSeoProvider()]);
        $post = new \WP_Post([
            'ID' => 9,
            'post_title' => 'Plain Title',
            'post_excerpt' => 'Plain excerpt',
        ]);

        $transformer = new SEOTransformer($settings, $registry);
        $payload = $transformer->transform($post);

        self::assertNotNull($payload);
        self::assertNull($payload['provider']);
        self::assertSame('Plain Title', $payload['title']);
        self::assertSame('Plain excerpt', $payload['description']);
    }
}
