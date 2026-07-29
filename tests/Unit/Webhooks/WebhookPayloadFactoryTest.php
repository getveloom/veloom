<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Webhooks;

use Blockshift\Webhooks\WebhookPayloadFactory;
use PHPUnit\Framework\TestCase;

final class WebhookPayloadFactoryTest extends TestCase
{
    public function testCreatesStructuredWebhookPayloads(): void
    {
        $factory = new WebhookPayloadFactory('https://example.com/', 'Blockshift Demo');

        $payload = $factory->create(
            'content_updated',
            [
                'resource' => [
                    'type' => 'post',
                    'id' => 88,
                    'slug' => 'example-post',
                    'status' => 'publish',
                ],
                'meta' => [
                    'postId' => 88,
                ],
            ]
        );

        self::assertSame('content_updated', $payload['event']);
        self::assertSame('https://example.com/', $payload['site']['url']);
        self::assertSame('Blockshift Demo', $payload['site']['name']);
        self::assertSame('post', $payload['resource']['type']);
        self::assertSame(88, $payload['resource']['id']);
        self::assertSame(['postId' => 88], $payload['meta']);
    }

    public function testNormalizesInvalidResourceAndMetaValuesToEmptyArrays(): void
    {
        $factory = new WebhookPayloadFactory('https://example.com/', 'Blockshift Demo');
        $payload = $factory->create(
            'settings_updated',
            [
                'resource' => 'invalid',
                'meta' => 'invalid',
            ]
        );

        self::assertSame([], $payload['resource']);
        self::assertSame([], $payload['meta']);
    }
}
