<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Preview;

use Blockshift\Preview\PreviewTokenCodec;
use PHPUnit\Framework\TestCase;

final class PreviewTokenCodecTest extends TestCase
{
    public function testCreatesAndValidatesSignedPreviewTokens(): void
    {
        $codec = new PreviewTokenCodec();
        $token = $codec->create(42, 'preview-secret', 900, 1_754_000_000);

        $decoded = $codec->decode($token, 42, 'preview-secret', 1_754_000_300);

        self::assertIsArray($decoded);
        self::assertSame(42, $decoded['post_id']);
        self::assertSame(1_754_000_900, $decoded['exp']);
    }

    public function testRejectsTokensForWrongContentOrExpiredTokens(): void
    {
        $codec = new PreviewTokenCodec();
        $token = $codec->create(42, 'preview-secret', 120, 1_754_000_000);

        self::assertNull($codec->decode($token, 99, 'preview-secret', 1_754_000_030));
        self::assertNull($codec->decode($token, 42, 'preview-secret', 1_754_000_121));
    }
}
