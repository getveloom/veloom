<?php

declare(strict_types=1);

namespace Veloom\Syndication;

use Veloom\Settings\SettingsRepository;
use Veloom\Cache\CacheManager;

/**
 * Content Mirror Scheduler — Phase 23.
 *
 * Schedules and executes background pull syncs from a remote veloom instance.
 * Uses wp_cron for scheduling — no extra infrastructure required.
 *
 * Settings keys:
 *   syndication_mirror_sources  array   [{url, token, post_types[], interval_minutes}]
 *   syndication_conflict_strategy string  overwrite|skip|fork (default: skip)
 *
 * Cron hook: veloom_mirror_sync
 */
final class ContentMirrorScheduler
{
    public const CRON_HOOK = 'veloom_mirror_sync';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FederationManager $federation,
        private readonly SyndicationLog $log,
        private readonly CacheManager $cache,
    ) {
    }

    // ------------------------------------------------------------------
    // Scheduling
    // ------------------------------------------------------------------

    /**
     * Register the wp_cron schedule and hook.
     * Called from BootstrapPremium after service registration.
     *
     * Each source can define its own interval_minutes. We register a single
     * frequent hook (every 5 minutes) and let runAll() decide per-source
     * whether enough time has passed since the last sync.
     */
    public function registerCron(): void
    {
        // P1 #18: Register the custom schedule unconditionally, BEFORE calling
        // wp_next_scheduled(), so it exists when wp_schedule_event() is called.
        add_filter('cron_schedules', static function (array $schedules): array {
            if (! isset($schedules['veloom_five_minutes'])) {
                $schedules['veloom_five_minutes'] = [
                    'interval' => 300,
                    'display'  => 'Every 5 Minutes (veloom)',
                ];
            }
            return $schedules;
        });

        add_action(self::CRON_HOOK, [$this, 'runAll']);

        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'veloom_five_minutes', self::CRON_HOOK);
        }
    }

    /**
     * Run a full sync pass for all configured mirror sources.
     * Called by the cron hook and by the WP-CLI syndication sync command.
     *
     * @param  callable|null $progress  Callback (processed, total, source_url) for CLI progress.
     * @return array<string, int>  Map of source_url => posts_imported
     */
    public function runAll(?callable $progress = null): array
    {
        $sources = $this->settings->get('syndication_mirror_sources', []);

        if (! is_array($sources) || empty($sources)) {
            return [];
        }

        $results = [];

        foreach ($sources as $source) {
            $url              = (string) ($source['url'] ?? '');
            $token            = (string) ($source['token'] ?? '');
            $postTypes        = (array)  ($source['post_types'] ?? ['post', 'page']);
            $intervalMinutes  = max(5, (int) ($source['interval_minutes'] ?? 60));

            if ($url === '') {
                continue;
            }

            // Per-source interval: skip this source if it was synced recently.
            if (! $this->isDueForSync($url, $intervalMinutes)) {
                continue;
            }

            $imported      = $this->syncSource($url, $token, $postTypes, $progress);
            $results[$url] = $imported;

            // Record the last-synced timestamp for this source.
            $this->recordLastSynced($url);
        }

        return $results;
    }

    /**
     * Pull and import all published posts from a single remote veloom instance.
     *
     * @param  string   $sourceUrl  Base URL of the remote veloom instance.
     * @param  string   $token      Bearer token for authentication.
     * @param  string[] $postTypes  Post types to import.
     * @param  callable|null $progress
     * @return int  Number of posts imported or updated.
     */
    public function syncSource(
        string $sourceUrl,
        string $token,
        array $postTypes = ['post', 'page'],
        ?callable $progress = null
    ): int {
        $imported = 0;
        $page     = 1;

        // P1 #19: try the Premium AI endpoint first; fall back to the standard
        // /posts endpoint (available in both Free and Premium) on 404 or 402.
        $useFallback = false;
        $totalPages  = 1; // initialised here so the do-while condition is always defined

        do {
            if ($useFallback) {
                $url = trailingslashit($sourceUrl)
                    . 'wp-json/veloom/v1/posts'
                    . '?per_page=50&page=' . $page . '&status=publish';
            } else {
                $url = trailingslashit($sourceUrl)
                    . 'wp-json/veloom/v1/ai/sitemap-embeddings'
                    . '?per_page=50&page=' . $page;
            }

            $response = wp_remote_get($url, [
                'timeout' => 30,
                'headers' => array_filter([
                    'Authorization' => $token !== '' ? "Bearer {$token}" : '',
                    'User-Agent'    => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.2'),
                ]),
            ]);

            $statusCode = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);

            // On 404 / 402 from the Premium endpoint, retry once via the Free endpoint.
            if (! $useFallback && in_array($statusCode, [402, 404], true)) {
                $useFallback = true;
                $page        = 1;
                continue;
            }

            if (is_wp_error($response) || $statusCode !== 200) {
                break;
            }

            $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

            // The AI endpoint returns {items:[...], total_pages:N}.
            // The standard /posts endpoint returns a flat array with pagination
            // in X-WP-TotalPages / X-WP-Total response headers.
            if ($useFallback) {
                $items      = is_array($body) && ! isset($body['items']) ? $body : ($body['items'] ?? []);
                $totalPages = (int) wp_remote_retrieve_header($response, 'X-WP-TotalPages');
                if ($totalPages < 1) {
                    $totalPages = 1;
                }
            } else {
                $items      = $body['items'] ?? [];
                $totalPages = (int) ($body['total_pages'] ?? 1);
            }

            if (empty($items)) {
                break;
            }

            foreach ($items as $item) {
                // Normalise the item — /posts returns different field names.
                if ($useFallback) {
                    $item['slug']  = $item['slug']  ?? ($item['post_name']  ?? '');
                    $item['title'] = $item['title'] ?? ($item['post_title'] ?? '');
                    $item['type']  = $item['type']  ?? ($item['post_type']  ?? 'post');
                    $item['id']    = $item['id']    ?? ($item['ID']          ?? 0);
                }

                if (! in_array($item['type'] ?? '', $postTypes, true)) {
                    continue;
                }

                $localId = $this->importItem($item, $sourceUrl, $token);

                if ($localId > 0) {
                    $imported++;
                }

                if ($progress !== null) {
                    $progress($imported, $body['total'] ?? 0, $sourceUrl);
                }
            }

            $page++;
        } while ($page <= $totalPages);

        // Invalidate relevant caches after a sync.
        if ($imported > 0) {
            $this->cache->invalidateTags(['posts:collection', 'pages:collection', 'routes:collection']);
        }

        return $imported;
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Import or update a single item from the sitemap-embeddings payload.
     * Returns the local post ID (new or existing), or 0 on skip.
     *
     * @param  array<string, mixed> $item
     */
    private function importItem(array $item, string $sourceUrl, string $token): int
    {
        $slug     = (string) ($item['slug']  ?? '');
        $title    = (string) ($item['title'] ?? '');
        $postType = (string) ($item['type']  ?? 'post');
        $sourceId = (int)    ($item['id']    ?? 0);

        if ($slug === '' || $title === '') {
            return 0;
        }

        // Fetch the full post from the remote instance.
        $fullPost = $this->fetchRemotePost($sourceUrl, $token, $postType, $slug);

        if ($fullPost === null) {
            return 0;
        }

        // Check for an existing syndicated copy by source ID + instance.
        $existingId = $this->findExistingBySourceId($sourceId, $sourceUrl);

        if ($existingId > 0) {
            // Update existing.
            $this->updateLocalPost($existingId, $fullPost);
            $this->applyTerms($existingId, $fullPost, $fullPost['type'] ?? 'post');
            $this->federation->recordSync($existingId, $sourceUrl, $fullPost['canonical_url'] ?? '', $sourceId);

            $this->log->record([
                'post_id'    => $existingId,
                'target_url' => home_url(),
                'status_code' => 200,
                'success'    => true,
                'message'    => "Updated post #{$existingId} from {$sourceUrl}",
            ]);

            return $existingId;
        }

        // Check for slug conflict.
        $conflict = $this->federation->detectConflict($slug, $postType);

        if ($conflict['conflict']) {
            if ($conflict['strategy'] === 'skip') {
                return 0;
            }

            if ($conflict['strategy'] === 'fork') {
                $slug = $this->federation->forkSlug($slug, $postType);
            }
            // 'overwrite' falls through to create/update with existing slug.
        }

        // Apply veloom/syndication_transform filter before import.
        $fullPost = (array) apply_filters('veloom/syndication_transform', $fullPost, $sourceUrl);

        // Resolve local author ID from the remote author login/email.
        $localAuthorId = $this->resolveLocalAuthor($fullPost);

        $newId = wp_insert_post([
            'post_title'   => $title,
            'post_name'    => $slug,
            'post_type'    => $postType,
            'post_status'  => 'publish',
            'post_content' => wp_kses_post((string) ($fullPost['content'] ?? '')),
            'post_excerpt' => sanitize_textarea_field((string) ($fullPost['excerpt'] ?? '')),
            'post_author'  => $localAuthorId,
        ], true);

        if (is_wp_error($newId)) {
            $this->log->record([
                'post_id'    => 0,
                'target_url' => home_url(),
                'status_code' => 500,
                'success'    => false,
                'message'    => $newId->get_error_message(),
            ]);

            return 0;
        }

        $canonicalUrl = $fullPost['canonical_url'] ?? trailingslashit($sourceUrl) . $slug;
        $this->federation->recordSync((int) $newId, $sourceUrl, $canonicalUrl, $sourceId);

        // Apply taxonomy terms from the remote post.
        $this->applyTerms((int) $newId, $fullPost, $postType);

        $this->log->record([
            'post_id'    => (int) $newId,
            'target_url' => home_url(),
            'status_code' => 201,
            'success'    => true,
            'message'    => "Imported new post #{$newId} from {$sourceUrl}",
        ]);

        return (int) $newId;
    }

    /**
     * Fetch a single post's full payload from a remote veloom instance.
     *
     * @return array<string, mixed>|null
     */
    private function fetchRemotePost(string $sourceUrl, string $token, string $postType, string $slug): ?array
    {
        // Use routes endpoint to resolve slug → ID.
        $routesUrl = trailingslashit($sourceUrl) . 'wp-json/veloom/v1/routes?slug=' . rawurlencode($slug);

        $response = wp_remote_get($routesUrl, [
            'timeout' => 15,
            'headers' => array_filter([
                'Authorization' => $token !== '' ? "Bearer {$token}" : '',
            ]),
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $routes = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        $route  = $routes['routes'][0] ?? null;

        if ($route === null) {
            return null;
        }

        $remoteId = (int) ($route['id'] ?? 0);

        if ($remoteId <= 0) {
            return null;
        }

        $endpoint = match ($postType) {
            'page'  => 'pages',
            default => 'posts',
        };

        $postUrl  = trailingslashit($sourceUrl) . "wp-json/veloom/v1/{$endpoint}/{$remoteId}";
        $response = wp_remote_get($postUrl, [
            'timeout' => 15,
            'headers' => array_filter([
                'Authorization' => $token !== '' ? "Bearer {$token}" : '',
            ]),
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        // P0 #5: Never call get_permalink() with the remote post ID — that
        // resolves a local post, not the remote one. Always construct the
        // canonical URL from the source base URL + slug.
        return array_merge($data, [
            'canonical_url' => trailingslashit($sourceUrl) . ($data['slug'] ?? $slug),
        ]);
    }

    /**
     * Find a local post that was previously synced from a given source instance + source ID.
     */
    private function findExistingBySourceId(int $sourceId, string $sourceUrl): int
    {
        if ($sourceId <= 0) {
            return 0;
        }

        global $wpdb;

        $postId = $wpdb->get_var($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = pm.post_id
             WHERE pm.meta_key = %s AND pm.meta_value = %d
               AND pm2.meta_key = %s AND pm2.meta_value = %s
             LIMIT 1",
            FederationManager::META_SOURCE_ID,
            $sourceId,
            FederationManager::META_SOURCE,
            $sourceUrl
        ));

        return $postId ? (int) $postId : 0;
    }

    /**
     * Update an existing local post with fresh data from the remote instance.
     *
     * @param array<string, mixed> $data
     */
    private function updateLocalPost(int $postId, array $data): void
    {
        $update = ['ID' => $postId];

        if (isset($data['title'])) {
            $update['post_title'] = sanitize_text_field((string) $data['title']);
        }

        if (isset($data['content'])) {
            $update['post_content'] = wp_kses_post((string) $data['content']);
        }

        if (isset($data['excerpt'])) {
            $update['post_excerpt'] = sanitize_textarea_field((string) $data['excerpt']);
        }

        // Update author if remote provides author data.
        $localAuthorId = $this->resolveLocalAuthor($data);
        if ($localAuthorId > 0) {
            $update['post_author'] = $localAuthorId;
        }

        if (count($update) > 1) {
            wp_update_post($update);
        }
    }

    /**
     * Resolve a local WordPress user ID from remote post author data.
     *
     * Tries (in order):
     *   1. Match by author login
     *   2. Match by author email
     *   3. Fall back to site admin (user ID 1)
     *
     * @param  array<string, mixed> $fullPost  Remote post payload.
     */
    private function resolveLocalAuthor(array $fullPost): int
    {
        $author = $fullPost['author'] ?? $fullPost['_author'] ?? [];

        if (! is_array($author)) {
            return 1;
        }

        // Try login match.
        $login = (string) ($author['login'] ?? $author['slug'] ?? '');
        if ($login !== '') {
            $user = get_user_by('login', $login);
            if ($user) {
                return $user->ID;
            }
        }

        // Try email match.
        $email = (string) ($author['email'] ?? '');
        if ($email !== '' && is_email($email)) {
            $user = get_user_by('email', $email);
            if ($user) {
                return $user->ID;
            }
        }

        /**
         * Allow themes/plugins to resolve the author ID when no match is found.
         *
         * @param int                  $authorId  Resolved author ID (default: 1).
         * @param array<string, mixed> $author    Author data from the remote post.
         */
        return (int) apply_filters('veloom/syndication_resolve_author', 1, $author);
    }

    /**
     * Apply taxonomy terms from the remote post payload to a local post.
     *
     * Handles both built-in taxonomies (category, post_tag) and custom ones.
     * Terms are created locally if they don't exist yet.
     *
     * @param  array<string, mixed> $fullPost  Remote post payload.
     */
    private function applyTerms(int $postId, array $fullPost, string $postType): void
    {
        // Remote payload may contain 'terms' as {taxonomy: [{name, slug}, ...]} or
        // 'categories' / 'tags' as flat arrays for backwards compat.
        $termMap = [];

        if (isset($fullPost['terms']) && is_array($fullPost['terms'])) {
            $termMap = $fullPost['terms'];
        } else {
            // Backwards-compat: extract category/tag arrays.
            if (! empty($fullPost['categories']) && is_array($fullPost['categories'])) {
                $termMap['category'] = $fullPost['categories'];
            }
            if (! empty($fullPost['tags']) && is_array($fullPost['tags'])) {
                $termMap['post_tag'] = $fullPost['tags'];
            }
        }

        if (empty($termMap)) {
            return;
        }

        foreach ($termMap as $taxonomy => $terms) {
            $taxonomy = (string) $taxonomy;

            if (! taxonomy_exists($taxonomy)) {
                continue;
            }

            $termIds = [];

            foreach ((array) $terms as $term) {
                $termName = (string) ($term['name'] ?? $term['label'] ?? (is_string($term) ? $term : ''));
                $termSlug = (string) ($term['slug'] ?? sanitize_title($termName));

                if ($termName === '') {
                    continue;
                }

                // Get or create the term.
                $existing = get_term_by('slug', $termSlug, $taxonomy);

                if ($existing instanceof \WP_Term) {
                    $termIds[] = $existing->term_id;
                } else {
                    $created = wp_insert_term($termName, $taxonomy, ['slug' => $termSlug]);
                    if (! is_wp_error($created)) {
                        $termIds[] = (int) $created['term_id'];
                    }
                }
            }

            if (! empty($termIds)) {
                // Replace (not append) terms to ensure removed remote terms
                // are also removed locally on subsequent syncs.
                wp_set_post_terms($postId, $termIds, $taxonomy, false);
                // Note: append=false replaces all existing terms for this taxonomy.
            }
        }
    }

    /**
     * Returns true when a source is due for a sync based on its interval_minutes setting.
     */
    private function isDueForSync(string $sourceUrl, int $intervalMinutes): bool
    {
        $lastSynced = (int) get_transient('veloom_mirror_last_sync_' . md5($sourceUrl));
        return $lastSynced === 0 || (time() - $lastSynced) >= ($intervalMinutes * 60);
    }

    /**
     * Record the current timestamp as the last-synced time for a source.
     */
    private function recordLastSynced(string $sourceUrl): void
    {
        // Store for 24 hours — the cron will re-check against interval_minutes.
        set_transient('veloom_mirror_last_sync_' . md5($sourceUrl), time(), DAY_IN_SECONDS);
    }
}
