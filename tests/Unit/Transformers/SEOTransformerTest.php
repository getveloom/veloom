<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Transformers;

use TypeBlock\SEO\Providers\AioSeoProvider;
use TypeBlock\SEO\Providers\RankMathSeoProvider;
use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\SEO\SeoProviderRegistry;
use TypeBlock\Stubs\WordPressState;
use TypeBlock\Tests\Unit\TypeBlockTestCase;
use TypeBlock\Transformers\SEOTransformer;

final class SEOTransformerTest extends TypeBlockTestCase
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
