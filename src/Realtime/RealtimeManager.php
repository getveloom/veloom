<?php

declare(strict_types=1);

namespace Veloom\Realtime;

use Veloom\Settings\SettingsRepository;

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
    private const MAX_RUNTIME        = 25;  // default seconds before reconnect cycle

    /** Maximum value the filter is allowed to set (caps shared-hosting limits). */
    private const MAX_RUNTIME_CEILING = 300;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SseEmitter $emitter,
        private readonly SseBackendInterface $backend,
        private readonly ChannelRegistry $channelRegistry,
    ) {
    }

    /**
     * Start the SSE stream for the given channel.
     *
     * Blocks until max runtime is reached (or connection is aborted), then
     * exits so the client's built-in `retry:` reconnect fires.
     *
     * Max runtime is filterable:
     * ```php
     * // Extend to 60 s on managed hosting with higher PHP timeouts:
     * add_filter('veloom/realtime_max_duration', fn () => 60);
     * ```
     *
     * Last-Event-ID replay:
     * When the client reconnects it sends the `Last-Event-ID` header with the
     * ID of the last event it received. The stream loop passes this to
     * `backend->drain()` so any events published between disconnection and
     * reconnection are immediately replayed before entering the polling loop.
     * Backends that don't support replay (TransientSseBackend) simply ignore
     * the ID and drain normally — no client-side changes required.
     *
     * @param  string      $channelKey    Channel to stream.
     * @param  string|null $lastEventId   Value of the `Last-Event-ID` request header (may be null).
     */
    public function stream(string $channelKey, ?string $lastEventId = null): never
    {
        /**
         * Filter the maximum SSE stream duration in seconds.
         *
         * Lower values reduce reconnect overhead on slow networks; higher values
         * reduce connection churn on managed hosts with elevated PHP timeouts.
         * Capped at MAX_RUNTIME_CEILING (300 s) to avoid surprising timeouts.
         *
         * @param int    $seconds     Default max runtime in seconds.
         * @param string $channelKey  The channel being streamed.
         */
        $maxRuntime = (int) apply_filters('veloom/realtime_max_duration', self::MAX_RUNTIME, $channelKey);
        $maxRuntime = max(5, min(self::MAX_RUNTIME_CEILING, $maxRuntime));

        ignore_user_abort(true);
        set_time_limit($maxRuntime + 10);

        $this->emitter->open();
        $this->emitter->retry(3000);

        $connectionId = $this->channelRegistry->registerConnection($channelKey);

        $this->emitter->emit(
            RealtimeEvent::TYPE_CONNECTED,
            [
                'channel'    => $channelKey,
                'serverTime' => gmdate('Y-m-d\TH:i:sP'),
                'maxRuntime' => $maxRuntime,
                'backend'    => $this->backend->name(),
            ]
        );

        // ----------------------------------------------------------------
        // Last-Event-ID replay: re-deliver any events missed during a
        // reconnect gap before entering the normal polling loop.
        // ----------------------------------------------------------------
        if ($lastEventId !== null && $lastEventId !== '') {
            $this->replayMissedEvents($channelKey, $lastEventId);
        }

        $startTime     = time();
        $lastHeartbeat = time();

        try {
            while (true) {
                if (connection_aborted()) {
                    break;
                }

                if ((time() - $startTime) >= $maxRuntime) {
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
     * Replay events that were published after $lastEventId.
     *
     * Calls `backend->drain()` with the last-seen event ID. Backends that
     * store a bounded event log (e.g. a Redis LIST or extended transient
     * buffer) can use this to return only events published after the given ID.
     * Backends that don't implement selective replay simply drain everything
     * currently in the queue — at worst causing a harmless duplicate of the
     * most recent event.
     */
    private function replayMissedEvents(string $channelKey, string $lastEventId): void
    {
        // The SseBackendInterface drain() signature accepts only channelKey.
        // We extend replay support by calling a drainSince() method when the
        // backend implements it, falling back to a plain drain() otherwise.
        if (method_exists($this->backend, 'drainSince')) {
            /** @phpstan-ignore-next-line */
            $events = $this->backend->drainSince($channelKey, $lastEventId);
        } else {
            $events = $this->backend->drain($channelKey);
        }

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
