<?php

declare(strict_types=1);

namespace TypeBlock\Realtime;

use TypeBlock\Settings\SettingsRepository;

/**
 * Manages the real-time event stream session.
 *
 * v0.14.0: RealtimeManager is now backend-agnostic. It delegates all
 * event queueing and draining to an SseBackendInterface implementation:
 *
 *   - TransientSseBackend  (default — works on any PHP host, ≤1 s latency)
 *   - RedisPubSubBackend   (sub-100 ms latency when Redis is configured)
 *
 * The active backend is resolved by the DI container in Bootstrap based on
 * the `realtime_backend` setting ('transient' | 'redis').
 *
 * Connection lifecycle
 * --------------------
 *   1. Client connects → connect() registers with the backend → returns connectionId
 *   2. Stream loop polls backend.drain() on each tick
 *   3. On disconnect / timeout → disconnect() deregisters from backend
 *
 * The ChannelRegistry is notified at each step so the /realtime/channels
 * endpoint has accurate connection counts.
 */
final class RealtimeManager
{
    private const HEARTBEAT_INTERVAL = 8;   // seconds between heartbeat comments
    private const POLL_INTERVAL      = 1;   // seconds between drain() calls
    private const MAX_RUNTIME        = 25;  // seconds before reconnect cycle

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SseEmitter $emitter,
        private readonly SseBackendInterface $backend,
        private readonly ChannelRegistry $channelRegistry,
    ) {
    }

    /**
     * Start the SSE stream for the given channel.
     * Blocks until max runtime is reached, then exits (client reconnects).
     */
    public function stream(string $channelKey): never
    {
        ignore_user_abort(true);
        set_time_limit(self::MAX_RUNTIME + 10);

        $this->emitter->open();
        $this->emitter->retry(3000);

        $connectionId = $this->channelRegistry->registerConnection($channelKey);

        $this->emitter->emit(
            RealtimeEvent::TYPE_CONNECTED,
            [
                'channel'    => $channelKey,
                'serverTime' => gmdate('Y-m-d\TH:i:sP'),
                'maxRuntime' => self::MAX_RUNTIME,
                'backend'    => $this->backend->name(),
            ]
        );

        $startTime     = time();
        $lastHeartbeat = time();

        try {
            while (true) {
                if (connection_aborted()) {
                    break;
                }

                if ((time() - $startTime) >= self::MAX_RUNTIME) {
                    break;
                }

                if ((time() - $lastHeartbeat) >= self::HEARTBEAT_INTERVAL) {
                    $this->emitter->heartbeat();
                    $lastHeartbeat = time();
                }

                $this->drainAndEmit($channelKey);
                sleep(self::POLL_INTERVAL);
            }
        } finally {
            $this->channelRegistry->deregisterConnection($channelKey, $connectionId);
        }

        exit;
    }

    /**
     * Enqueue an event for delivery on the given channel.
     * Called from WordPress hooks — not during the SSE request.
     */
    public function enqueue(string $channelKey, RealtimeEvent $event): void
    {
        $this->backend->publish($channelKey, $event);
        $this->channelRegistry->recordEvent($channelKey);
    }

    /**
     * Build the canonical per-post channel key.
     */
    public static function channelForPost(int $postId): string
    {
        return 'post:' . $postId;
    }

    /**
     * The global channel receives all content-level events.
     */
    public static function globalChannel(): string
    {
        return 'global';
    }

    private function drainAndEmit(string $channelKey): void
    {
        $events = $this->backend->drain($channelKey);

        foreach ($events as $eventData) {
            if (! is_array($eventData)) {
                continue;
            }

            $this->emitter->emit(
                (string) ($eventData['type']    ?? 'unknown'),
                (array)  ($eventData['payload'] ?? []),
                (string) ($eventData['id']      ?? '')
            );
        }
    }
}
