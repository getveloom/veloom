<?php

declare(strict_types=1);

namespace TypeBlock\Syndication;

use TypeBlock\Settings\SettingsRepository;

/**
 * Syndication Log — Phase 23.
 *
 * Lightweight delivery log for syndication push events, stored as a
 * WordPress transient (ring-buffer of the last N entries).
 *
 * No extra database table required — works on standard shared hosting.
 */
final class SyndicationLog
{
    private const OPTION_KEY = 'typeblock_syndication_log';
    private const MAX_ENTRIES = 200;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * Record a push attempt.
     *
     * @param array<string, mixed> $entry  Fields: post_id, target_url, status_code, success, message, duration_ms
     */
    public function record(array $entry): void
    {
        $log   = $this->all();
        $entry = array_merge([
            'id'          => $this->generateId(),
            'timestamp'   => gmdate('c'),
            'post_id'     => 0,
            'target_url'  => '',
            'status_code' => 0,
            'success'     => false,
            'message'     => '',
            'duration_ms' => 0,
            'retries'     => 0,
        ], $entry);

        array_unshift($log, $entry);

        // Trim to max.
        if (count($log) > self::MAX_ENTRIES) {
            $log = array_slice($log, 0, self::MAX_ENTRIES);
        }

        update_option(self::OPTION_KEY, $log, false);
    }

    /**
     * Returns the full log, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $raw = get_option(self::OPTION_KEY, []);
        return is_array($raw) ? $raw : [];
    }

    /**
     * Returns the last $limit entries, optionally filtered by post_id or success status.
     *
     * @param  int       $limit
     * @param  int|null  $postId
     * @param  bool|null $successOnly
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 50, ?int $postId = null, ?bool $successOnly = null): array
    {
        $log = $this->all();

        if ($postId !== null) {
            $log = array_values(array_filter($log, fn ($e) => (int) $e['post_id'] === $postId));
        }

        if ($successOnly !== null) {
            $log = array_values(array_filter($log, fn ($e) => (bool) $e['success'] === $successOnly));
        }

        return array_slice($log, 0, $limit);
    }

    /**
     * Clears the full log.
     */
    public function clear(): void
    {
        delete_option(self::OPTION_KEY);
    }

    private function generateId(): string
    {
        return bin2hex(random_bytes(8));
    }
}
