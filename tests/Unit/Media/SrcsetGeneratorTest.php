<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Media;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Media\SrcsetGenerator;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for responsive srcset/sizes generation from attachment metadata.
 */
final class SrcsetGeneratorTest extends veloomTestCase
{
    private SrcsetGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = new SrcsetGenerator();
    }

    /**
     * @param array<string, mixed>|false $meta
     */
    private function seedAttachment(int $id, array|false $meta, string|false $url): void
    {
        if ($meta !== false) {
            WordPressState::$options['__attachment_meta'][$id] = $meta;
        }
        if ($url !== false) {
            WordPressState::$options['__attachment_url'][$id] = $url;
        }
    }

    #[Test]
    public function returnsEmptyWhenNoMetadataAndNoUrl(): void
    {
        $this->assertSame([], $this->generator->generate(999));
    }

    #[Test]
    public function returnsFullSizeOnlyWhenNoRegisteredSizes(): void
    {
        $this->seedAttachment(1, ['width' => 1200, 'height' => 800], 'https://example.com/img.jpg');

        $variants = $this->generator->generate(1);

        $this->assertCount(1, $variants);
        $this->assertSame('full', $variants[0]['size']);
        $this->assertSame(1200, $variants[0]['width']);
        $this->assertSame('https://example.com/img.jpg', $variants[0]['url']);
    }

    #[Test]
    public function buildsVariantsForRegisteredSizesSortedByWidth(): void
    {
        $this->seedAttachment(2, [
            'file'   => '2026/08/photo.jpg',
            'width'  => 1600,
            'height' => 1200,
            'sizes'  => [
                'medium'    => ['file' => 'photo-300x225.jpg', 'width' => 300, 'height' => 225],
                'thumbnail' => ['file' => 'photo-150x150.jpg', 'width' => 150, 'height' => 150],
                'large'     => ['file' => 'photo-1024x768.jpg', 'width' => 1024, 'height' => 768],
            ],
        ], 'https://example.com/wp-content/uploads/2026/08/photo.jpg');

        $variants = $this->generator->generate(2);

        // 3 sizes + full, sorted ascending by width.
        $widths = array_column($variants, 'width');
        $this->assertSame([150, 300, 1024, 1600], $widths);

        // Intermediate URLs are built from baseurl + subdir + file.
        $thumb = $variants[0];
        $this->assertSame('thumbnail', $thumb['size']);
        $this->assertSame(
            'https://example.com/wp-content/uploads/2026/08/photo-150x150.jpg',
            $thumb['url']
        );

        // Full size is last and uses the attachment URL.
        $this->assertSame('full', $variants[3]['size']);
        $this->assertSame('https://example.com/wp-content/uploads/2026/08/photo.jpg', $variants[3]['url']);
    }

    #[Test]
    public function skipsMalformedSizeEntries(): void
    {
        $this->seedAttachment(3, [
            'file'   => '2026/08/x.jpg',
            'width'  => 800,
            'height' => 600,
            'sizes'  => [
                'good'   => ['file' => 'x-300x225.jpg', 'width' => 300, 'height' => 225],
                'nofile' => ['width' => 100, 'height' => 100], // missing file → skipped
                'bad'    => 'not-an-array',                    // not array → skipped
            ],
        ], 'https://example.com/wp-content/uploads/2026/08/x.jpg');

        $variants = $this->generator->generate(3);

        // Only the good intermediate + full.
        $this->assertSame(['good', 'full'], array_column($variants, 'size'));
    }

    #[Test]
    public function sizesFallsBackTo100vwWithoutMetadata(): void
    {
        $this->assertSame('100vw', $this->generator->sizes(404));
    }

    #[Test]
    public function sizesReturnsCalculatedStringWithMetadata(): void
    {
        $this->seedAttachment(4, ['width' => 1024, 'height' => 768], 'https://example.com/y.jpg');

        $sizes = $this->generator->sizes(4);

        $this->assertStringContainsString('1024px', $sizes);
    }
}
