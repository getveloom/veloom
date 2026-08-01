<?php

declare(strict_types=1);

namespace Blockshift\Realtime;

use Blockshift\Settings\SettingsRepository;

/**
 * Manages the real-time event stream session.
 *
 * The RealtimeManager sits between the HTTP controller and the low-level
 * SseEmitter. It handles:
 *
 *  - Connection setup (sending the initial "connected" event)
 *  - Heartbeat loop with configurable interval
 *  - Publishing pending events stored in the WordPress transient queue
 *  - Stream timeout management to avoid zombie PHP processes
 *
 * Architecture note
 * -----------------
 * PHP is a request/response language; true persistent WebSocket connections
 * require an external process manager (Ratchet, Swoole, Reverb, etc.).
 * Blockshift's SSE approach runs a long-polling loop within the WordPress
 * REST request lifecycle:
 *
 *   1. Client opens GET /wp-json/blockshift/v1/realtime/stream?token=…
 *   2. PHP holds the connection open for up to $maxRuntime seconds
 *   3. Every $heartbeatInterval seconds a heartbeat comment is sent
 *   4. When a draft is saved WordPress stores an event in a short-lived
 *      transient; the next poll cycle picks it up and broadcasts it
 *   5. The client reconnects automatically (SSE spec) when the loop ends
 *
 * This model requires no additional infrastructure and works on any shared
 * host that allows long-running PHP processes (most do for ≤ 30 s).
 */
final class RealtimeManager
{
    private const TRANSIENT_PREFIX  = 'blockshift_sse_queue_';
    private const DEFAULT_TTL       = 30;
    private const HEARTBEAT_INTERVAL = 8;  // seconds between heartbeats
    private const POLL_INTERVAL      = 1;  // seconds between queue polls
    private const MAX_RUNTIME        = 25; // seconds before closing + reconnect

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SseEmitter $emitter,
    ) {
    }

    /**
     * Start the SSE stream for a given channel key (post ID or "global").
     * Blocks execution until max runtime is reached, then exits.
     */
    public function stream(string $channelKey): never
    {
        // Prevent WordPress from buffering or interfering.
        if (function_exists('wp_ob_end_flush_all')) {
            // Do not call the WP flush — we manage output ourselves.
        }

        ignore_user_abort(true);
        set_time_limit(self::DEFAULT_TTL + 10);

        $this->emitter->open();
        $this->emitter->retry(3000);

        // Send the initial connected event.
        $this->emitter->emit(
            RealtimeEvent::TYPE_CONNECTED,
            [
                'channel'   => $channelKey,
                'serverTime' => gmdate('Y-m-d\TH:i:sP'),
                'maxRuntime' => self::MAX_RUNTIME,
            ]
        );

        $startTime     = time();
        $lastHeartbeat = time();

        while (true) {
            // Check if the client disconnected.
            if (connection_aborted()) {
                break;
            }

            $elapsed = time() - $startTime;

            // Close gracefully before PHP's own timeout.
            if ($elapsed >= self::MAX_RUNTIME) {
                break;
            }

            // Send heartbeat on schedule.
            if ((time() - $lastHeartbeat) >= self::HEARTBEAT_INTERVAL) {
                $this->emitter->heartbeat();
                $lastHeartbeat = time();
            }

            // Drain the event queue for this channel.
            $this->drainQueue($channelKey);

            sleep(self::POLL_INTERVAL);
        }

        exit;
    }

    /**
     * Enqueue a real-time event for the given channel.
     * Called from WordPress save hooks — not during the SSE request itself.
     */
    public function enqueue(string $channelKey, RealtimeEvent $event): void
    {
        $transientKey = self::TRANSIENT_PREFIX . md5($channelKey);
        $queue        = get_transient($transientKey);

        if (! is_array($queue)) {
            $queue = [];
        }

        $queue[] = $event->toArray();

        // Keep the queue alive for 60 s — plenty of time for the SSE loop.
        set_transient($transientKey, $queue, 60);
    }

    /**
     * Publish all queued events for a channel and clear the queue.
     */
    private function drainQueue(string $channelKey): void
    {
        $transientKey = self::TRANSIENT_PREFIX . md5($channelKey);
        $queue        = get_transient($transientKey);

        if (! is_array($queue) || $queue === []) {
            return;
        }

        // Clear before emitting to avoid duplicate delivery on overlap.
        delete_transient($transientKey);

        foreach ($queue as $eventData) {
            if (! is_array($eventData)) {
                continue;
            }

            $this->emitter->emit(
                (string) ($eventData['type'] ?? 'unknown'),
                (array)  ($eventData['payload'] ?? []),
                (string) ($eventData['id'] ?? '')
            );
        }
    }

    /**
     * Build the canonical channel key for a given post.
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
}
