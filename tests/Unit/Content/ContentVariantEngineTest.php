<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Content;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Content\ContentVariantEngine;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

final class ContentVariantEngineTest extends veloomTestCase
{
    private function engine(array $settings = []): ContentVariantEngine
    {
        return new ContentVariantEngine($this->settings($settings));
    }

    #[Test]
    public function disabledAlwaysReturnsDefault(): void
    {
        $engine = $this->engine([
            'content_variants' => false,
            'variant_split'    => ['a' => 50, 'b' => 50],
        ]);

        self::assertSame('default', $engine->select('b', 'post:1'));
        self::assertFalse($engine->isEnabled());
    }

    #[Test]
    public function explicitAllowedVariantWins(): void
    {
        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => ['a' => 50, 'b' => 50],
        ]);

        self::assertSame('b', $engine->select('b', 'post:1'));
        self::assertSame('a', $engine->select('a', 'post:1'));
    }

    #[Test]
    public function explicitDisallowedVariantFallsBackToWeightedPick(): void
    {
        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => ['a' => 100],
        ]);

        // 'zzz' is not in the split → weighted pick, which is 100% 'a'.
        self::assertSame('a', $engine->select('zzz', 'post:1'));
    }

    #[Test]
    public function weightedPickIsDeterministicPerStickyKey(): void
    {
        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => ['a' => 50, 'b' => 50],
        ]);

        $first  = $engine->select(null, 'post:42');
        $second = $engine->select(null, 'post:42');

        self::assertSame($first, $second);
        self::assertContains($first, ['a', 'b']);
    }

    #[Test]
    public function hundredPercentSplitAlwaysSelectsThatVariant(): void
    {
        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => ['treatment' => 100],
        ]);

        foreach (['post:1', 'post:2', 'post:99', 'x'] as $key) {
            self::assertSame('treatment', $engine->select(null, $key));
        }
    }

    #[Test]
    public function emptySplitReturnsDefault(): void
    {
        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => [],
        ]);

        self::assertSame('default', $engine->select(null, 'post:1'));
        self::assertSame(['default'], $engine->allowedVariants());
    }

    #[Test]
    public function variantSelectFilterCanOverrideChoice(): void
    {
        WordPressState::$filters['veloom/variant_select'] = [
            static fn (): string => 'b',
        ];

        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => ['a' => 100, 'b' => 0], // weight would pick 'a'
        ]);

        self::assertSame('b', $engine->select(null, 'post:1'));
    }

    #[Test]
    public function labelsAreNormalizedAndSanitized(): void
    {
        $engine = $this->engine([
            'content_variants' => true,
            'variant_split'    => ['A ' => 50, 'B!!' => 50],
        ]);

        self::assertSame(['a', 'b'], array_keys($engine->split()));
        // Requested label is normalized before the allow-list check.
        self::assertSame('a', $engine->select('  A ', 'post:1'));
    }
}
