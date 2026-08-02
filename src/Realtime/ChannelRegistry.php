<?php

declare(strict_types=1);

namespace TypeBlock\Realtime;

/**
 * Tracks active SSE channels and their subscriber counts.
 *
 * The registry sits in front of the active SseBackendInterface and provides
 * the `/realtime/channels` API endpoint with a consistent view of what is
 * currently active — regardless of which backend is in use.
 *
 * Channel metadata is stored in a short-lived WordPress transient so it
 * survives across PHP processes without requiring a shared memory layer.
 */
final class ChannelRegistry
{
    private const META_PREFIX = 'typeblock_channel_meta_';
    private const INDEX_KEY   = 'typeblock_channel_index';
    private const TTL         = 120; // seconds

    public function __construct(
        private readonly SseBackendInterface $backend,
    ) {
    }

    /**
     * Register a new SSE connection and return a connection ID.
     */
    public function registerConnection(string $channelKey): string
    {
        $this->touchChannel($channelKey);
        return $this->backend->connect($channelKey);
    }

    /**
     * Deregister an SSE connection.
     */
    public function deregisterConnection(string $channelKey, string $connectionId): void
    {
        $this->backend->disconnect($channelKey, $connectionId);
        $this->refreshChannelMeta($channelKey);
    }

    /**
     * Return a summary of all known active channels.
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        $index = get_transient(self::INDEX_KEY);
        $index = is_array($index) ? $index : [];
        $result = [];

        foreach ($index as $channelKey) {
            $meta = get_transient(self::META_PREFIX . md5($channelKey));

            if (! is_array($meta)) {
                continue;
            }

            $result[] = [
                'channel'     => $channelKey,
                'connections' => (int) ($meta['connections'] ?? 0),
                'lastEventAt' => $meta['lastEventAt'] ?? null,
                'backend'     => $this->backend->name(),
            ];
        }

        return $result;
    }

    /**
     * Return the total number of active SSE connections across all channels.
     */
    public function totalConnections(): int
    {
        return $this->backend->activeConnectionCount();
    }

    /**
     * Mark that an event was published on this channel.
     */
    public function recordEvent(string $channelKey): void
    {
        $this->updateMeta($channelKey, ['lastEventAt' => gmdate('Y-m-d\TH:i:sP')]);
    }

    private function touchChannel(string $channelKey): void
    {
        // Ensure channel appears in the index.
        $index = get_transient(self::INDEX_KEY);
        $index = is_array($index) ? $index : [];

        if (! in_array($channelKey, $index, true)) {
            $index[] = $channelKey;
            set_transient(self::INDEX_KEY, $index, self::TTL);
        }

        $this->refreshChannelMeta($channelKey);
    }

    private function refreshChannelMeta(string $channelKey): void
    {
        $existing = get_transient(self::META_PREFIX . md5($channelKey));
        $existing = is_array($existing) ? $existing : [];
        $this->updateMeta($channelKey, $existing);
    }

    /** @param array<string, mixed> $data */
    private function updateMeta(string $channelKey, array $data): void
    {
        $key      = self::META_PREFIX . md5($channelKey);
        $existing = get_transient($key);
        $existing = is_array($existing) ? $existing : [];
        $merged   = array_merge($existing, $data);
        set_transient($key, $merged, self::TTL);
    }
}
