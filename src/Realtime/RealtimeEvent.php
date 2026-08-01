<?php

declare(strict_types=1);

namespace Blockshift\Realtime;

/**
 * Value object representing a single real-time event to be broadcast.
 */
final class RealtimeEvent
{
    public const TYPE_DRAFT_SAVED    = 'draft.saved';
    public const TYPE_POST_PUBLISHED = 'post.published';
    public const TYPE_POST_UPDATED   = 'post.updated';
    public const TYPE_POST_DELETED   = 'post.deleted';
    public const TYPE_CONNECTED      = 'connected';
    public const TYPE_HEARTBEAT      = 'heartbeat';

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public readonly string $type,
        public readonly array $payload,
        public readonly string $id = '',
        public readonly int $timestamp = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function make(string $type, array $payload): self
    {
        return new self(
            type: $type,
            payload: $payload,
            id: uniqid('bs_', true),
            timestamp: time(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type'      => $this->type,
            'payload'   => $this->payload,
            'id'        => $this->id,
            'timestamp' => $this->timestamp,
        ];
    }
}
