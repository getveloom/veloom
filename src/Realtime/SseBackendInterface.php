<?php

declare(strict_types=1);

namespace TypeBlock\Realtime;

/**
 * Contract for SSE event queue backends.
 *
 * TypeBlock ships two implementations:
 *   - TransientSseBackend  (default — works on any PHP host)
 *   - RedisPubSubBackend   (sub-100 ms latency when Redis is available)
 *
 * The active backend is resolved at runtime by RealtimeManager based on
 * the `realtime_backend` setting. All backends must be stateless and
 * safe to call from concurrent PHP processes.
 */
interface SseBackendInterface
{
    /**
     * Enqueue an event for delivery to all subscribers of the channel.
     * Called from WordPress save hooks — not during the SSE request.
     */
    public function publish(string $channelKey, RealtimeEvent $event): void;

    /**
     * Return and clear all pending events for a channel.
     * Called from inside the SSE stream loop on each poll cycle.
     *
     * @return array<int, array<string, mixed>>
     */
    public function drain(string $channelKey): array;

    /**
     * Register a new SSE connection for the channel.
     * Returns a unique connection identifier.
     */
    public function connect(string $channelKey): string;

    /**
     * Deregister an SSE connection.
     */
    public function disconnect(string $channelKey, string $connectionId): void;

    /**
     * Return the number of active connections across all channels.
     */
    public function activeConnectionCount(): int;

    /**
     * Return the backend identifier string (e.g. 'transient', 'redis').
     */
    public function name(): string;
}
