<?php

declare(strict_types=1);

namespace Veloom\Edge;

use Generator;
use Veloom\Settings\SettingsRepository;

/**
 * StreamingResponseEngine — Chunked JSON streaming for large collection responses.
 *
 * ARCHITECTURE FIX B-1:
 * - Accepts a Generator<int, mixed> as the primary input so items are never
 *   fully loaded into memory before streaming starts.
 * - All JSON encoding uses JSON_THROW_ON_ERROR so errors are caught and
 *   surfaced to the client rather than silently producing broken responses.
 * - A structured error chunk is sent when streaming fails mid-transmission,
 *   so clients can detect truncation instead of treating partial data as complete.
 * - streamArray() provides backwards-compatible access for callers that already
 *   have a materialized array.
 */
final class StreamingResponseEngine
{
    /** Maximum allowed chunk size to prevent memory bloat. */
    private const MAX_CHUNK_SIZE = 100;

    public function __construct(
        private readonly SettingsRepository $settings
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Determine if streaming should be used for a given collection size.
     */
    public function shouldStream(int $itemCount): bool
    {
        if (! $this->settings->streamingEnabled()) {
            return false;
        }

        return $itemCount > $this->settings->streamingMinItems();
    }

    /**
     * Get the chunk size for a content type, respecting filter and bounds.
     */
    public function getChunkSize(string $contentType = ''): int
    {
        $base = $this->settings->streamingChunkSize();

        // Allow per-content-type customization via filter.
        $filtered = apply_filters('veloom/stream_chunk_size', $base, $contentType);

        return max(1, min((int) $filtered, self::MAX_CHUNK_SIZE));
    }

    /**
     * Stream items from a Generator, emitting chunks as they are produced.
     *
     * ARCHITECTURE FIX B-1 — Generator-based streaming:
     * Items are fetched one batch at a time from the Generator, so peak memory
     * usage is bounded by chunk_size × item_size rather than total_items × item_size.
     *
     * @param Generator<int, mixed> $items      Yields one item at a time.
     * @param array<string, mixed>  $metadata   Optional metadata included in the opening frame.
     * @param string                $contentType Used for per-type chunk-size filter.
     * @param int|null              $totalItems  If known up-front, included in the opening frame.
     */
    public function stream(
        Generator $items,
        array $metadata = [],
        string $contentType = '',
        ?int $totalItems = null
    ): void {
        $chunkSize = $this->getChunkSize($contentType);

        // Send streaming headers before any output.
        header('Content-Type: application/json; charset=utf-8');
        header('Transfer-Encoding: chunked');
        header('Cache-Control: no-store');
        header('X-Veloom-Streaming: true');

        // Opening frame — delivers metadata immediately so the client knows
        // a stream is starting before any items arrive.
        $opening = [
            'status'      => 'streaming',
            'chunk_size'  => $chunkSize,
            'total_items' => $totalItems,
            'metadata'    => $metadata,
        ];

        try {
            $this->sendChunk(json_encode($opening, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
        } catch (\JsonException $e) {
            // Opening frame itself failed — nothing has reached the client yet.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing exception, not HTML output
            throw new \RuntimeException('Cannot start stream: metadata is not JSON-serializable. ' . $e->getMessage(), 0, $e);
        }

        // Stream item chunks.
        $chunk      = [];
        $chunkIndex = 0;
        $itemsSent  = 0;

        try {
            foreach ($items as $item) {
                $chunk[] = $item;

                if (count($chunk) >= $chunkSize) {
                    $this->emitChunk($chunk, $chunkIndex++);
                    $itemsSent += count($chunk);
                    $chunk = [];
                }
            }

            // Emit any remaining items in the final partial chunk.
            if (! empty($chunk)) {
                $this->emitChunk($chunk, $chunkIndex++);
                $itemsSent += count($chunk);
            }

            // Closing frame — client uses this to confirm the stream is complete.
            $this->sendChunk(json_encode([
                'status'           => 'complete',
                'total_chunks_sent' => $chunkIndex,
                'total_items_sent'  => $itemsSent,
            ], JSON_THROW_ON_ERROR) . "\n");

            flush();
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[veloom][StreamingResponseEngine] Stream failed at chunk ' . $chunkIndex . ': ' . $e->getMessage());
            }

            // Emit error frame so client can detect incomplete streams.
            try {
                $this->sendChunk(json_encode([
                    'status'          => 'error',
                    'error'           => 'Stream interrupted',
                    'chunks_received' => $chunkIndex,
                    'items_received'  => $itemsSent,
                ], JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT) . "\n");
            } catch (\Throwable) {
                // Last resort — write raw marker so the client is never left hanging.
                echo "\n{\"status\":\"error\",\"error\":\"stream_failed\"}\n";
            }

            flush();
        }
    }

    /**
     * Convenience wrapper for callers that already hold a materialized array.
     *
     * Validates JSON-serializability of all items BEFORE headers are sent,
     * so errors result in a proper HTTP error response rather than a broken stream.
     *
     * @param array<int, mixed>    $items
     * @param array<string, mixed> $metadata
     */
    public function streamArray(array $items, array $metadata = [], string $contentType = ''): void
    {
        if (! $this->shouldStream(count($items))) {
            return; // Caller should fall back to a standard WP_REST_Response.
        }

        // Validate serializability before touching headers.
        try {
            foreach ($items as $item) {
                json_encode($item, JSON_THROW_ON_ERROR);
            }
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing exception, not HTML output
                'Cannot stream collection: one or more items are not JSON-serializable. ' . $e->getMessage(),
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing exception, not HTML output
                $e
            );
        }

        $this->sendServerPushHints($items);

        $this->stream(
            $this->arrayToGenerator($items),
            $metadata,
            $contentType,
            count($items)
        );
    }

    // ------------------------------------------------------------------
    // Static preload hint builders
    // ------------------------------------------------------------------

    /**
     * Build HTTP/2 preload hints for featured images.
     *
     * @param array<int, mixed> $items
     * @return array<int, array{url: string, as: string}>
     */
    public static function buildImagePreloadHints(array $items): array
    {
        $hints = [];
        foreach ($items as $item) {
            if (isset($item['featured_image']['url']) && is_string($item['featured_image']['url'])) {
                $hints[] = ['url' => $item['featured_image']['url'], 'as' => 'image'];
            }
        }
        return $hints;
    }

    /**
     * Build HTTP/2 preload hints for SEO OG images.
     *
     * @param array<int, mixed> $items
     * @return array<int, array{url: string, as: string}>
     */
    public static function buildMetadataPreloadHints(array $items): array
    {
        $hints = [];
        foreach ($items as $item) {
            if (isset($item['seo']['og_image']) && is_string($item['seo']['og_image'])) {
                $hints[] = ['url' => $item['seo']['og_image'], 'as' => 'image'];
            }
        }
        return $hints;
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Emit a single chunk frame as chunked transfer encoding.
     *
     * @param array<int, mixed> $items
     */
    private function emitChunk(array $items, int $index): void
    {
        $frame = [
            'chunk_index' => $index,
            'item_count'  => count($items),
            'items'       => $items,
        ];

        $this->sendChunk(json_encode($frame, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }

    /**
     * Write a chunked-transfer-encoding frame to the output buffer.
     */
    private function sendChunk(string $data): void
    {
        if (ob_get_level()) {
            ob_end_flush();
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SSE/streaming chunked frame, not HTML
        echo dechex(strlen($data)) . "\r\n" . $data . "\r\n";
        flush();
    }

    /**
     * Send HTTP/2 Server Push preload hints for an array of items.
     *
     * @param array<int, mixed> $items
     */
    private function sendServerPushHints(array $items): void
    {
        /** @var array<int, array{url: string, as: string}> $hints */
        $hints = apply_filters('veloom/stream_server_push_hints', [], $items);

        foreach ($hints as $hint) {
            if (
                isset($hint['url'], $hint['as'])
                && is_string($hint['url'])
                && is_string($hint['as'])
                && filter_var($hint['url'], FILTER_VALIDATE_URL)
            ) {
                header(sprintf('Link: <%s>; rel=preload; as=%s', esc_url_raw($hint['url']), sanitize_key($hint['as'])), false);
            }
        }
    }

    /**
     * Convert a materialized array into a Generator<int, mixed>.
     *
     * @param array<int, mixed> $items
     * @return Generator<int, mixed>
     */
    private function arrayToGenerator(array $items): Generator
    {
        yield from $items;
    }
}
