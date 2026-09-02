<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Content;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Content\ComponentContentMap;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;
use Veloom\Transformers\BlockTransformer;
use Veloom\Transformers\CustomBlockMappingRegistry;

final class ComponentContentMapTest extends veloomTestCase
{
    private function map(?CustomBlockMappingRegistry $registry = null): ComponentContentMap
    {
        return new ComponentContentMap(new BlockTransformer($registry));
    }

    #[Test]
    public function itMapsABlockToComponentTypePropsAndCacheKey(): void
    {
        $node = $this->map()->mapBlock([
            'blockName'   => 'core/heading',
            'attrs'       => ['level' => 3],
            'innerHTML'   => '<h3>Pricing</h3>',
            'innerBlocks' => [],
        ]);

        self::assertSame('core/heading', $node['block']);
        self::assertSame('heading', $node['type']);
        self::assertSame('Heading', $node['component']);
        self::assertSame(3, $node['props']['level']);
        self::assertSame('Pricing', $node['props']['content']);
        self::assertStringStartsWith('veloom_component_', $node['cacheKey']);
        self::assertSame([], $node['children']);
    }

    #[Test]
    public function cacheKeyIsStableForIdenticalNodesAndDiffersOnPropChange(): void
    {
        $a = $this->map()->mapBlock([
            'blockName' => 'core/paragraph',
            'attrs'     => [],
            'innerHTML' => '<p>Same</p>',
        ]);
        $b = $this->map()->mapBlock([
            'blockName' => 'core/paragraph',
            'attrs'     => [],
            'innerHTML' => '<p>Same</p>',
        ]);
        $c = $this->map()->mapBlock([
            'blockName' => 'core/paragraph',
            'attrs'     => [],
            'innerHTML' => '<p>Different</p>',
        ]);

        self::assertSame($a['cacheKey'], $b['cacheKey']);
        self::assertNotSame($a['cacheKey'], $c['cacheKey']);
    }

    #[Test]
    public function itRecursesInnerBlocksIntoChildrenAndStripsFlatChildrenFromProps(): void
    {
        $node = $this->map()->mapBlock([
            'blockName'   => 'core/columns',
            'attrs'       => [],
            'innerHTML'   => '',
            'innerBlocks' => [
                [
                    'blockName'   => 'core/column',
                    'attrs'       => [],
                    'innerHTML'   => '',
                    'innerBlocks' => [
                        [
                            'blockName' => 'core/heading',
                            'attrs'     => ['level' => 2],
                            'innerHTML' => '<h2>Left</h2>',
                        ],
                    ],
                ],
            ],
        ]);

        self::assertSame('Columns', $node['component']);
        // Flat children removed from props once represented as tree children.
        self::assertArrayNotHasKey('children', $node['props']);

        self::assertCount(1, $node['children']);
        $column = $node['children'][0];
        self::assertSame('Column', $column['component']);
        self::assertCount(1, $column['children']);
        self::assertSame('Heading', $column['children'][0]['component']);
        self::assertSame('Left', $column['children'][0]['props']['content']);
    }

    #[Test]
    public function itHonorsCustomBlockMappingForUnknownBlocks(): void
    {
        $registry = new CustomBlockMappingRegistry([
            'acme/hero' => [
                'type'      => 'hero',
                'component' => 'HeroBanner',
                'props'     => static fn (array $ctx): array => [
                    'headline' => (string) ($ctx['attributes']['headline'] ?? ''),
                ],
            ],
        ]);

        $node = $this->map($registry)->mapBlock([
            'blockName'   => 'acme/hero',
            'attrs'       => ['headline' => 'Welcome'],
            'innerHTML'   => '',
            'innerBlocks' => [],
        ]);

        self::assertSame('acme/hero', $node['block']);
        self::assertSame('HeroBanner', $node['component']);
        self::assertSame('Welcome', $node['props']['headline']);
    }

    #[Test]
    public function componentMapFilterCanOverrideANode(): void
    {
        WordPressState::$filters['veloom/component_map_core_heading'] = [
            static function (array $node): array {
                $node['props']['injected'] = true;

                return $node;
            },
        ];

        $node = $this->map()->mapBlock([
            'blockName' => 'core/heading',
            'attrs'     => ['level' => 2],
            'innerHTML' => '<h2>Hi</h2>',
        ]);

        self::assertTrue($node['props']['injected']);
    }

    #[Test]
    public function mapBlocksSkipsEmptyNodes(): void
    {
        $nodes = $this->map()->mapBlocks([
            ['blockName' => '', 'attrs' => [], 'innerHTML' => ''],
            ['blockName' => 'core/heading', 'attrs' => ['level' => 2], 'innerHTML' => '<h2>Kept</h2>'],
        ]);

        self::assertCount(1, $nodes);
        self::assertSame('Heading', $nodes[0]['component']);
    }
}
