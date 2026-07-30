<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Transformers;

use Blockshift\Transformers\BlockTransformer;
use Blockshift\Transformers\CustomBlockMappingRegistry;
use PHPUnit\Framework\TestCase;

final class BlockTransformerTest extends TestCase
{
    public function testTransformsHeadingBlockIntoComponentPayload(): void
    {
        $transformer = new BlockTransformer();

        $result = $transformer->transformBlock(
            [
                'blockName' => 'core/heading',
                'attrs' => ['level' => 2],
                'innerHTML' => '<h2>About us</h2>',
                'innerBlocks' => [],
            ]
        );

        self::assertSame('heading', $result['type']);
        self::assertSame('Heading', $result['component']);
        self::assertSame(2, $result['props']['level']);
        self::assertSame('About us', $result['props']['content']);
    }

    public function testFallsBackToUnknownBlockShape(): void
    {
        $transformer = new BlockTransformer();

        $result = $transformer->transformBlock(
            [
                'blockName' => 'vendor/custom-block',
                'attrs' => ['foo' => 'bar'],
                'innerHTML' => '<div>Custom</div>',
                'innerBlocks' => [],
            ]
        );

        self::assertSame('vendor/custom-block', $result['props']['name']);
        self::assertSame('UnknownBlock', $result['component']);
    }

    public function testUsesCustomBlockMappingRegistryForUnknownBlocks(): void
    {
        $transformer = new BlockTransformer(
            new CustomBlockMappingRegistry(
                [
                    'vendor/custom-block' => [
                        'type' => 'hero',
                        'component' => 'HeroBanner',
                        'props' => static fn (array $context): array => [
                            'headline' => strip_tags((string) $context['html']),
                            'alignment' => (string) ($context['attributes']['align'] ?? 'full'),
                            'children' => $context['children'],
                        ],
                    ],
                ]
            )
        );

        $result = $transformer->transformBlock(
            [
                'blockName' => 'vendor/custom-block',
                'attrs' => ['align' => 'wide'],
                'innerHTML' => '<div><strong>Custom hero</strong></div>',
                'innerBlocks' => [
                    [
                        'blockName' => 'core/paragraph',
                        'attrs' => [],
                        'innerHTML' => '<p>Nested text</p>',
                        'innerBlocks' => [],
                    ],
                ],
            ]
        );

        self::assertSame('hero', $result['type']);
        self::assertSame('HeroBanner', $result['component']);
        self::assertSame('Custom hero', $result['props']['headline']);
        self::assertSame('wide', $result['props']['alignment']);
        self::assertSame('paragraph', $result['props']['children'][0]['type']);
    }

    public function testIgnoresInvalidCustomBlockMappingDefinitions(): void
    {
        $transformer = new BlockTransformer(
            new CustomBlockMappingRegistry(
                [
                    'vendor/custom-block' => [
                        'component' => 'HeroBanner',
                    ],
                ]
            )
        );

        $result = $transformer->transformBlock(
            [
                'blockName' => 'vendor/custom-block',
                'attrs' => [],
                'innerHTML' => '<div>Custom</div>',
                'innerBlocks' => [],
            ]
        );

        self::assertSame('UnknownBlock', $result['component']);
        self::assertSame('vendor/custom-block', $result['props']['name']);
    }

    public function testTransformsMediaTextBlockIntoStructuredPayload(): void
    {
        $transformer = new BlockTransformer();

        $result = $transformer->transformBlock(
            [
                'blockName' => 'core/media-text',
                'attrs' => [
                    'mediaType' => 'image',
                    'mediaUrl' => 'https://example.com/image.jpg',
                    'mediaAlt' => 'Alt text',
                    'mediaId' => 24,
                    'mediaPosition' => 'right',
                ],
                'innerHTML' => '',
                'innerBlocks' => [
                    [
                        'blockName' => 'core/paragraph',
                        'attrs' => [],
                        'innerHTML' => '<p>Hello world</p>',
                        'innerBlocks' => [],
                    ],
                ],
            ]
        );

        self::assertSame('media-text', $result['type']);
        self::assertSame('MediaText', $result['component']);
        self::assertSame('right', $result['props']['mediaPosition']);
        self::assertSame('image', $result['props']['mediaType']);
        self::assertSame('paragraph', $result['props']['children'][0]['type']);
    }

    public function testTransformsTableBlockIntoHeadAndBodyRows(): void
    {
        $transformer = new BlockTransformer();

        $result = $transformer->transformBlock(
            [
                'blockName' => 'core/table',
                'attrs' => [],
                'innerHTML' => '<figure class="wp-block-table"><table><thead><tr><th>Name</th><th>Role</th></tr></thead><tbody><tr><td>Simon</td><td>Founder</td></tr></tbody></table></figure>',
                'innerBlocks' => [],
            ]
        );

        self::assertSame('table', $result['type']);
        self::assertSame([['Name', 'Role']], $result['props']['head']);
        self::assertSame([['Simon', 'Founder']], $result['props']['body']);
    }

    public function testTransformsLatestPostsBlockIntoStructuredPayload(): void
    {
        $transformer = new BlockTransformer();

        $result = $transformer->transformBlock(
            [
                'blockName' => 'core/latest-posts',
                'attrs' => [
                    'postType' => 'post',
                    'postsToShow' => 4,
                    'order' => 'ASC',
                    'orderBy' => 'title',
                    'excerptLength' => 18,
                    'showAuthor' => true,
                    'showDate' => false,
                ],
                'innerHTML' => '',
                'innerBlocks' => [],
            ]
        );

        self::assertSame('latest-posts', $result['type']);
        self::assertSame('LatestPosts', $result['component']);
        self::assertSame(4, $result['props']['postsToShow']);
        self::assertSame('ASC', $result['props']['order']);
        self::assertSame('title', $result['props']['orderBy']);
        self::assertSame(18, $result['props']['excerptLength']);
        self::assertTrue($result['props']['showAuthor']);
        self::assertFalse($result['props']['showDate']);
    }

    public function testTransformsSocialLinksContainerWithChildrenIntoTypedPayload(): void
    {
        $transformer = new BlockTransformer();

        $result = $transformer->transformBlock(
            [
                'blockName' => 'core/social-links',
                'attrs' => [
                    'align' => 'center',
                    'size' => 'has-large-icon-size',
                ],
                'innerHTML' => '',
                'innerBlocks' => [
                    [
                        'blockName' => 'core/social-link',
                        'attrs' => [
                            'service' => 'github',
                            'url' => 'https://github.com/blockshift',
                            'label' => 'GitHub',
                        ],
                        'innerHTML' => '',
                        'innerBlocks' => [],
                    ],
                ],
            ]
        );

        self::assertSame('social-links', $result['type']);
        self::assertSame('SocialLinks', $result['component']);
        self::assertSame('center', $result['props']['align']);
        self::assertCount(1, $result['props']['items']);
        self::assertSame('social-link', $result['props']['items'][0]['type']);
        self::assertSame('github', $result['props']['items'][0]['props']['service']);
        self::assertSame('https://github.com/blockshift', $result['props']['items'][0]['props']['url']);
    }
}
