<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Fields;

use Blockshift\Fields\FieldValueNormalizer;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class FieldValueNormalizerTest extends TestCase
{
    public function testNormalizesPostLikeObjectsIntoCompactPayloads(): void
    {
        $normalizer = new FieldValueNormalizer();
        $post = new class () {
            public int $ID = 14;
            public string $post_type = 'post';
            public string $post_name = 'launch';
            public string $post_title = 'Launch';
        };

        $result = $normalizer->normalize($post);

        self::assertSame(14, $result['id']);
        self::assertSame('post', $result['type']);
        self::assertSame('launch', $result['slug']);
        self::assertSame('Launch', $result['title']);
    }

    public function testNormalizesNestedFieldStructuresRecursively(): void
    {
        $normalizer = new FieldValueNormalizer();
        $term = new class () {
            public int $term_id = 5;
            public string $taxonomy = 'category';
            public string $slug = 'news';
            public string $name = 'News';
        };

        $result = $normalizer->normalize(
            [
                'publish_at' => new DateTimeImmutable('2026-07-29T13:00:00+00:00'),
                'related_term' => $term,
                'flags' => [true, false],
            ]
        );

        self::assertSame('2026-07-29T13:00:00+00:00', $result['publish_at']);
        self::assertSame('category', $result['related_term']['taxonomy']);
        self::assertSame('News', $result['related_term']['name']);
        self::assertSame([true, false], $result['flags']);
    }
}
