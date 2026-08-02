<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\SEO;

use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\Stubs\WordPressState;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

final class YoastSeoProviderTest extends TypeBlockTestCase
{
    public function testSupportsReturnsTrueWhenYoastMetaExists(): void
    {
        $provider = new YoastSeoProvider();
        $post = new \WP_Post(['ID' => 7]);
        WordPressState::$postMeta[7] = [
            '_yoast_wpseo_title' => 'Custom Title',
        ];

        self::assertTrue($provider->supports($post));
    }

    public function testSupportsReturnsFalseWhenNoYoastMetaIsPresent(): void
    {
        $provider = new YoastSeoProvider();
        $post = new \WP_Post(['ID' => 7]);
        WordPressState::$postMeta[7] = [];

        self::assertFalse($provider->supports($post));
    }

    public function testExtractReturnsTitleDescriptionAndSocialFields(): void
    {
        $provider = new YoastSeoProvider();
        $post = new \WP_Post(['ID' => 9]);
        WordPressState::$postMeta[9] = [
            '_yoast_wpseo_title' => 'Custom Title',
            '_yoast_wpseo_metadesc' => 'Custom description',
            '_yoast_wpseo_opengraph-title' => 'OG title',
            '_yoast_wpseo_opengraph-description' => 'OG description',
            '_yoast_wpseo_opengraph-image' => 'https://example.com/og.png',
            '_yoast_wpseo_meta-robots-noindex' => '1',
        ];

        $payload = $provider->extract($post);

        self::assertNotNull($payload);
        self::assertSame('Custom Title', $payload['title']);
        self::assertSame('Custom description', $payload['description']);
        self::assertSame('OG title', $payload['openGraph']['title']);
        self::assertSame('OG description', $payload['openGraph']['description']);
        self::assertSame('https://example.com/og.png', $payload['openGraph']['image']);
        self::assertSame('1', $payload['robots']);
    }
}
