<?php

declare(strict_types=1);

namespace Veloom\Realtime;

/**
 * Default SSE backend using WordPress transients.
 *
 * Works on any shared PHP host without additional infrastructure.
 * Latency is bounded by the poll interval in RealtimeManager (≤1 s).
 *
 * Data model:
 *   veloom_sse_queue_{md5(channel)}   → array of event data  (TTL 60 s)
 *   veloom_sse_conn_{md5(channel)}    → array of connection IDs  (TTL 120 s)
 *   veloom_sse_conn_count             → int total active connections (TTL 120 s)
 */
final class TransientSseBackend implements SseBackendInterface
{
    private const QUEUE_PREFIX = 'veloom_sse_queue_';
    private const CONN_PREFIX  = 'veloom_sse_conn_';
    private const COUNT_KEY    = 'veloom_sse_conn_count';

    public function publish(string $channelKey, RealtimeEvent $event): void
    {
        $key   = self::QUEUE_PREFIX . md5($channelKey);
        $queue = get_transient($key);
        $queue = is_array($queue) ? $queue : [];
        $queue[] = $event->toArray();
        set_transient($key, $queue, 60);
    }

    public function drain(string $channelKey): array
    {
        $key   = self::QUEUE_PREFIX . md5($channelKey);
        $queue = get_transient($key);

        if (! is_array($queue) || $queue === []) {
            return [];
        }

        delete_transient($key);
        return $queue;
    }

    /**
     * Drain only events published after $lastEventId.
     *
     * The transient queue holds at most 60 seconds of events. We scan it for
     * the last-seen ID and return everything after it, leaving the rest in
     * place so concurrent connections still see all events.
     *
     * If $lastEventId is not found (e.g. it expired) the entire queue is
     * drained normally — the reconnecting client may miss some events, but
     * that is acceptable for the transient backend.
     */
    public function drainSince(string $channelKey, string $lastEventId): array
    {
        $key   = self::QUEUE_PREFIX . md5($channelKey);
        $queue = get_transient($key);

        if (! is_array($queue) || $queue === []) {
            return [];
        }

        // Find the position of the last-seen event.
        $foundIdx = null;
        foreach ($queue as $idx => $event) {
            if (is_array($event) && ($event['id'] ?? '') === $lastEventId) {
                $foundIdx = (int) $idx;
                break;
            }
        }

        if ($foundIdx === null) {
            // Last event not in queue — return everything (catch-up).
            delete_transient($key);
            return $queue;
        }

        // Return only events after the last-seen one; leave the rest.
        $missed = array_values(array_slice($queue, $foundIdx + 1));

        // Update the queue to only keep events up to and including the last-seen.
        $keep = array_slice($queue, 0, $foundIdx + 1);
        if (empty($keep)) {
            delete_transient($key);
        } else {
            set_transient($key, $keep, 60);
        }

        return $missed;
    }

    public function connect(string $channelKey): string
    {
        $connId  = uniqid('tbc_', true);
        $key     = self::CONN_PREFIX . md5($channelKey);
        $conns   = get_transient($key);
        $conns   = is_array($conns) ? $conns : [];
        $conns[] = $connId;
        set_transient($key, $conns, 120);
        $this->incrementCount();
        return $connId;
    }

    public function disconnect(string $channelKey, string $connectionId): void
    {
        $key   = self::CONN_PREFIX . md5($channelKey);
        $conns = get_transient($key);

        if (is_array($conns)) {
            $conns = array_values(array_filter($conns, static fn (string $id): bool => $id !== $connectionId));
            set_transient($key, $conns, 120);
        }

        $this->decrementCount();
    }

    public function activeConnectionCount(): int
    {
        return (int) (get_transient(self::COUNT_KEY) ?: 0);
    }

    public function name(): string
    {
        return 'transient';
    }

    private function incrementCount(): void
    {
        $count = $this->activeConnectionCount();
        set_transient(self::COUNT_KEY, $count + 1, 120);
    }

    private function decrementCount(): void
    {
        $count = max(0, $this->activeConnectionCount() - 1);
        set_transient(self::COUNT_KEY, $count, 120);
    }
}
