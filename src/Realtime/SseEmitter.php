<?php

declare(strict_types=1);

namespace Veloom\Realtime;

/**
 * Low-level Server-Sent Events emitter.
 *
 * Handles the HTTP response headers and the SSE wire format. Designed to be
 * used once per request; call open() before any emit() calls.
 *
 * SSE wire format per spec:
 *   field: value\n
 *   \n          <- blank line terminates the event
 */
final class SseEmitter
{
    private bool $opened = false;

    /**
     * Send the required HTTP headers and disable output buffering.
     * Must be called before any output is written.
     */
    public function open(): void
    {
        if ($this->opened) {
            return;
        }

        $this->opened = true;

        // Disable PHP's output buffering layers.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/event-stream; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Accel-Buffering: no');   // Nginx: disable proxy buffering
        header('Connection: keep-alive');
    }

    /**
     * Emit a named SSE event with a JSON-encoded payload.
     *
     * @param array<string, mixed> $data
     */
    public function emit(string $event, array $data, ?string $id = null): void
    {
        if (! $this->opened) {
            $this->open();
        }

        if ($id !== null) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE protocol field, not HTML output
            echo 'id: ' . $id . "\n";
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE protocol field, not HTML output
        echo 'event: ' . $event . "\n";
        echo 'data: ' . wp_json_encode($data) . "\n\n";

        $this->flush();
    }

    /**
     * Emit a comment line — useful as a keep-alive heartbeat.
     */
    public function heartbeat(): void
    {
        if (! $this->opened) {
            $this->open();
        }

        echo ": heartbeat\n\n";
        $this->flush();
    }

    /**
     * Emit a retry hint telling the browser how long to wait before reconnecting.
     */
    public function retry(int $milliseconds): void
    {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE protocol field, not HTML output
        echo 'retry: ' . $milliseconds . "\n\n";
        $this->flush();
    }

    private function flush(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            // Not applicable for streaming — just flush output buffers.
        }

        flush();
    }
}
