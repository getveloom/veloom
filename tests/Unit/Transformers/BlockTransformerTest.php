<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Transformers;

use Blockshift\Transformers\BlockTransformer;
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
}
