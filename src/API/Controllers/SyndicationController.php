<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;
use Veloom\Syndication\FederationManager;
use Veloom\Syndication\SyndicationLog;
use Veloom\Syndication\SyndicationPusher;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Syndication Controller — Phase 23.
 *
 * Exposes the content syndication and federation pipeline as a REST API.
 *
 * Endpoints:
 *   GET  /syndication/feed          — structured JSON feed for upstream consumers
 *   POST /syndication/push/{id}     — push a post to configured downstream instances
 *   GET  /syndication/log           — delivery log for syndication pushes
 *   GET  /content/{id}/federation   — federation metadata for a syndicated post
 *   POST /syndication/receive       — receive a push from a remote instance (inbound)
 */
final class SyndicationController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly SyndicationPusher $pusher,
        private readonly FederationManager $federation,
        private readonly SyndicationLog $log,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // GET /syndication/feed
        register_rest_route($base, '/syndication/feed', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'feed'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'post_type' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Comma-separated post type filter.',
                ],
                'page'     => ['type' => 'integer', 'default' => 1,  'minimum' => 1,   'sanitize_callback' => 'absint'],
                'per_page' => ['type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        // POST /syndication/push/{id}
        register_rest_route($base, '/syndication/push/(?P<id>\d+)', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'push'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
                'target' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'esc_url_raw',
                    'description'       => 'Push to a specific target URL. Omit to push to all configured targets.',
                ],
                'full' => [
                    'type'    => 'boolean',
                    'default' => false,
                    'description' => 'Include full post_content in payload.',
                ],
            ],
        ]]);

        // GET /syndication/log
        register_rest_route($base, '/syndication/log', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'deliveryLog'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'limit'   => ['type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint'],
                'post_id' => ['type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        // GET /content/{id}/federation
        register_rest_route($base, '/content/(?P<id>\d+)/federation', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'federationInfo'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint'],
            ],
        ]]);

        // POST /syndication/receive  — inbound push from remote instance
        register_rest_route($base, '/syndication/receive', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'receive'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
        ]]);

        // POST /syndication/subscribe  — event-driven subscription registration
        register_rest_route($base, '/syndication/subscribe', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'subscribe'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'url' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'esc_url_raw',
                    'description'       => 'The remote veloom instance REST base URL to push events to.',
                ],
                'secret' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Shared secret for HMAC signing of push payloads.',
                ],
                'post_types' => [
                    'type'              => 'array',
                    'default'           => [],
                    'description'       => 'Post types to sync. Empty = all exposed types.',
                    'items'             => ['type' => 'string', 'sanitize_callback' => 'sanitize_key'],
                ],
            ],
        ]]);

        // GET  /syndication/subscribers — list registered downstream subscribers
        register_rest_route($base, '/syndication/subscribers', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'subscribers'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
        ]]);

        // DELETE /syndication/subscribers/{id} — remove a downstream subscriber
        register_rest_route($base, '/syndication/subscribers/(?P<id>[a-z0-9\-]+)', [[
            'methods'             => 'DELETE',
            'callback'            => [$this, 'unsubscribe'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'id' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key'],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /syndication/feed
     *
     * Returns a paginated, structured JSON feed of all published content —
     * designed for consumption by partner sites, CDNs, or downstream veloom instances.
     */
    public function feed(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType = (string) $request->get_param('post_type');
        $page     = (int)    $request->get_param('page');
        $perPage  = (int)    $request->get_param('per_page');

        $types = $postType !== ''
            ? array_filter(array_map('trim', explode(',', $postType)))
            : $this->exposedPostTypes();

        $cacheKey = 'syndication:feed:' . md5(implode(',', $types) . ":{$page}:{$perPage}");
        $cached   = $this->cache->get('veloom_syndication', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $query = new \WP_Query([
            'post_type'              => array_values($types),
            'post_status'            => 'publish',
            'posts_per_page'         => $perPage,
            'paged'                  => $page,
            'orderby'                => 'modified',
            'order'                  => 'DESC',
            'no_found_rows'          => false,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        $items = [];

        /** @var WP_Post[] $posts */
        $posts = $query->posts;
        foreach ($posts as $post) {
            $item = [
                'id'            => (int) $post->ID,
                'slug'          => $post->post_name,
                'title'         => $post->post_title,
                'type'          => $post->post_type,
                'status'        => $post->post_status,
                'modified_gmt'  => $post->post_modified_gmt,
                'canonical_url' => get_permalink($post->ID),
                'excerpt'       => wp_strip_all_tags($post->post_excerpt),
            ];

            /**
             * Allows plugins/themes to filter which fields appear in the syndication feed.
             *
             * @param array<string, mixed> $item  The feed item.
             * @param WP_Post              $post  The post object.
             */
            $item    = (array) apply_filters('veloom/syndication_include', $item, $post);
            $items[] = $item;
        }

        $total = (int) $query->found_posts;
        $payload = [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
            'source'      => home_url(),
        ];

        $this->cache->set('veloom_syndication', $cacheKey, $payload, $this->ttl(), ['syndication:collection']);

        return $this->respond($payload);
    }

    /**
     * POST /syndication/push/{id}
     *
     * Pushes a post to all (or a specific) configured downstream instances.
     */
    public function push(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = (int)    $request->get_param('id');
        $target = (string) ($request->get_param('target') ?? '');
        $full   = (bool)   $request->get_param('full');

        $post = get_post($postId);

        if (! $post instanceof WP_Post) {
            return $this->error('veloom_syndication_not_found', 'Post not found.', 404);
        }

        $options = ['full' => $full];

        if ($target !== '') {
            $result  = $this->pusher->pushToTarget($post, $target, '', '', $options);
            $results = [$result];
        } else {
            $results = $this->pusher->push($post, $options);
        }

        $success = ! empty(array_filter($results, fn ($r) => $r['success']));

        return $this->respond([
            'post_id'  => $postId,
            'pushed'   => $success,
            'total'    => count($results),
            'results'  => $results,
        ], $success ? 202 : 200);
    }

    /**
     * GET /syndication/log
     *
     * Returns the delivery log for syndication push events.
     */
    public function deliveryLog(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $limit  = (int) $request->get_param('limit');
        $postId = (int) $request->get_param('post_id');

        $entries = $this->log->recent($limit, $postId > 0 ? $postId : null);

        return $this->respond([
            'total'   => count($entries),
            'entries' => $entries,
        ]);
    }

    /**
     * GET /content/{id}/federation
     *
     * Returns the federation metadata for a syndicated post.
     */
    public function federationInfo(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId = (int) $request->get_param('id');

        $post = get_post($postId);

        if (! $post instanceof WP_Post) {
            return $this->error('veloom_syndication_not_found', 'Post not found.', 404);
        }

        $meta = $this->federation->getMetadata($postId);

        return $this->respond([
            'post_id'    => $postId,
            'federated'  => $meta !== null,
            'federation' => $meta,
        ]);
    }

    /**
     * POST /syndication/receive
     *
     * Receives an inbound syndication push from a remote veloom instance.
     * Creates or updates a local post based on conflict strategy.
     */
    public function receive(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = $request->get_json_params() ?? [];

        $sourceInstance = (string) ($body['source_instance'] ?? '');
        $sourceId       = (int)    ($body['source_id']       ?? 0);
        $postType       = (string) ($body['post_type']       ?? 'post');
        $slug           = (string) ($body['slug']            ?? '');
        $title          = (string) ($body['title']           ?? '');
        $canonicalUrl   = (string) ($body['canonical_url']   ?? '');

        if ($slug === '' || $title === '' || $sourceInstance === '') {
            return $this->error('veloom_syndication_invalid_payload', 'Missing required fields: source_instance, slug, title.', 400);
        }

        $conflict = $this->federation->detectConflict($slug, $postType);

        if ($conflict['conflict'] && $conflict['strategy'] === 'skip') {
            return $this->respond([
                'received'  => true,
                'action'    => 'skipped',
                'reason'    => 'slug_conflict',
                'post_id'   => null,
            ]);
        }

        if ($conflict['conflict'] && $conflict['strategy'] === 'fork') {
            $slug = $this->federation->forkSlug($slug, $postType);
        }

        $body = (array) apply_filters('veloom/syndication_transform', $body, $sourceInstance);

        $postId = wp_insert_post([
            'post_title'   => $title,
            'post_name'    => $slug,
            'post_type'    => $postType,
            'post_status'  => 'publish',
            'post_content' => $body['content'] ?? '',
            'post_excerpt' => $body['excerpt'] ?? '',
        ], true);

        if (is_wp_error($postId)) {
            return $this->error('veloom_syndication_insert_failed', $postId->get_error_message(), 500);
        }

        $this->federation->recordSync((int) $postId, $sourceInstance, $canonicalUrl, $sourceId);

        $this->cache->invalidateTags(['posts:collection', 'pages:collection', 'syndication:collection']);

        return $this->respond([
            'received' => true,
            'action'   => 'created',
            'post_id'  => (int) $postId,
        ], 201);
    }

    // ------------------------------------------------------------------
    // Event-driven syndication subscriber management
    // ------------------------------------------------------------------

    /**
     * POST /syndication/subscribe
     *
     * Registers a remote veloom instance as a downstream subscriber.
     * After registration, every `save_post` (for configured post types) will
     * automatically push the updated content to the subscriber URL via
     * `SyndicationPusher`. This turns cron-based mirroring into event-driven
     * near-real-time sync.
     *
     * Subscriber records are stored in `veloom_syndication_subscribers` option.
     */
    public function subscribe(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $url        = (string) $request->get_param('url');
        $secret     = (string) ($request->get_param('secret') ?? '');
        $postTypes  = (array)  ($request->get_param('post_types') ?? []);

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->error('veloom_syndication_invalid_url', 'A valid URL is required.', 400);
        }

        $subscribers = $this->loadSubscribers();

        // Deduplicate by URL.
        foreach ($subscribers as $existing) {
            if (rtrim((string) $existing['url'], '/') === rtrim($url, '/')) {
                return $this->error(
                    'veloom_syndication_duplicate_subscriber',
                    'A subscriber for this URL already exists.',
                    409
                );
            }
        }

        $id = wp_generate_uuid4();
        $subscribers[$id] = [
            'id'         => $id,
            'url'        => $url,
            'secret'     => $secret,
            'post_types' => array_values(array_filter(array_map('sanitize_key', $postTypes))),
            'created_at' => gmdate('c'),
            'active'     => true,
        ];

        $this->saveSubscribers($subscribers);

        /**
         * Fires when a new syndication subscriber is registered.
         *
         * @param string               $id           Subscriber ID.
         * @param array<string, mixed> $subscription Subscriber record.
         */
        do_action('veloom/syndication_subscriber_added', $id, $subscribers[$id]);

        return $this->respond([
            'id'         => $id,
            'url'        => $url,
            'post_types' => $subscribers[$id]['post_types'],
            'created_at' => $subscribers[$id]['created_at'],
        ], 201);
    }

    /**
     * GET /syndication/subscribers
     */
    public function subscribers(WP_REST_Request $request): WP_REST_Response
    {
        $subs = array_values(array_map(
            static function (array $sub): array {
                $sub['secret'] = '***'; // Never expose secrets in list responses.
                return $sub;
            },
            $this->loadSubscribers()
        ));

        return $this->respond(['subscribers' => $subs, 'count' => count($subs)]);
    }

    /**
     * DELETE /syndication/subscribers/{id}
     */
    public function unsubscribe(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id          = (string) $request->get_param('id');
        $subscribers = $this->loadSubscribers();

        if (! isset($subscribers[$id])) {
            return $this->error('veloom_syndication_subscriber_not_found', "No subscriber with id '{$id}' found.", 404);
        }

        unset($subscribers[$id]);
        $this->saveSubscribers($subscribers);

        do_action('veloom/syndication_subscriber_removed', $id);

        return $this->respond(['deleted' => true, 'id' => $id]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @return string[] */
    private function exposedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post', 'page']);
        return is_array($types) ? array_values($types) : ['post', 'page'];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadSubscribers(): array
    {
        $data = get_option('veloom_syndication_subscribers', []);
        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, array<string, mixed>> $subscribers
     */
    private function saveSubscribers(array $subscribers): void
    {
        update_option('veloom_syndication_subscribers', $subscribers, false);
    }
}
