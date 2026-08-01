<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

/**
 * Prevents duplicate webhook deliveries within a configurable time window.
 *
 * WordPress sometimes fires save_post, transition_post_status, and
 * clean_post_cache for the same logical change in quick succession. Without
 * deduplication this can result in multiple identical deliveries hitting
 * downstream endpoints within milliseconds of each other.
 *
 * Strategy
 * --------
 * A fingerprint is computed from (event, endpoint URL, resource ID). The
 * fingerprint is stored in a short-lived WordPress transient. If the same
 * fingerprint arrives again within the deduplication window the delivery is
 * suppressed.
 *
 * The default window is 5 seconds — long enough to absorb WordPress's
 * multi-hook bursts while short enough to allow legitimate rapid updates
 * (e.g. a developer publishing 10 posts via WP-CLI).
 */
final class EventDeduplicator
{
    private const TRANSIENT_PREFIX   = 'blockshift_dedup_';
    private const DEFAULT_WINDOW_SEC = 5;

    public function __construct(
        private readonly int $windowSeconds = self::DEFAULT_WINDOW_SEC,
    ) {
    }

    /**
     * Returns true when this delivery should be suppressed as a duplicate.
     *
     * @param array<string, mixed> $context
     */
    public function isDuplicate(string $event, string $endpointUrl, array $context): bool
    {
        $fingerprint = $this->fingerprint($event, $endpointUrl, $context);
        $transientKey = self::TRANSIENT_PREFIX . $fingerprint;

        if (get_transient($transientKey) !== false) {
            return true;
        }

        // Mark as seen for the deduplication window.
        set_transient($transientKey, 1, $this->windowSeconds);

        return false;
    }

    /**
     * Explicitly clear the deduplication record for a given combination.
     * Useful when a manual replay should always be allowed through.
     *
     * @param array<string, mixed> $context
     */
    public function clear(string $event, string $endpointUrl, array $context): void
    {
        $fingerprint  = $this->fingerprint($event, $endpointUrl, $context);
        delete_transient(self::TRANSIENT_PREFIX . $fingerprint);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function fingerprint(string $event, string $endpointUrl, array $context): string
    {
        $resourceId = (string) (
            $context['resource']['id']
            ?? $context['resource']['postId']
            ?? $context['resource']['post_id']
            ?? ''
        );

        return md5($event . '|' . $endpointUrl . '|' . $resourceId);
    }
}
