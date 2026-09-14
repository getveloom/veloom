<?php

declare(strict_types=1);

namespace Veloom;

use Veloom\API\Controllers\BatchController;
use Veloom\API\Controllers\HealthController;
use Veloom\API\Controllers\InboundWebhookController;
use Veloom\API\Controllers\LanguagesController;
use Veloom\API\Controllers\MediaController;
use Veloom\API\Controllers\MenusController;
use Veloom\API\Controllers\OpenApiController;
use Veloom\API\Controllers\PagesController;
use Veloom\API\Controllers\PostsController;
use Veloom\API\Controllers\PreviewController;
use Veloom\API\Controllers\PreviewTokensController;
use Veloom\API\Controllers\RevisionsController;
use Veloom\API\Controllers\RoutesController;
use Veloom\API\Controllers\SeoController;
use Veloom\API\Controllers\SettingsController;
use Veloom\API\Controllers\SiteController;
use Veloom\API\Controllers\SitemapController;
use Veloom\API\Controllers\TaxonomiesController;
use Veloom\API\Controllers\TypeScriptSdkController;
use Veloom\API\Controllers\UsersController;
use Veloom\API\Controllers\WebhookController;
use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\API\Middleware\CorsPolicy;
use Veloom\API\Middleware\RateLimiter;
use Veloom\API\Middleware\RestPerformanceManager;
use Veloom\API\Routes;
use Veloom\Auth\TokenManager;
use Veloom\Auth\JwtRevocationList;
use Veloom\Auth\RoutePermissionPolicy;
use Veloom\Cache\CacheManager;
use Veloom\CLI\Commands;
use Veloom\Fields\AcfFieldProvider;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Fields\FieldValueNormalizer;
use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\OpenAPI\Generator;
use Veloom\OpenAPI\SchemaBuilder;
use Veloom\Preview\PreviewManager;
use Veloom\Preview\PreviewTokenCodec;
use Veloom\Realtime\ChannelRegistry;
use Veloom\Realtime\RealtimeEventDispatcher;
use Veloom\Realtime\RealtimeManager;
use Veloom\Realtime\SseBackendInterface;
use Veloom\Realtime\SseEmitter;
use Veloom\Realtime\TransientSseBackend;
use Veloom\SDK\TypeScriptSdkGenerator;
use Veloom\SEO\Providers\YoastSeoProvider;
use Veloom\SEO\SeoProviderRegistry;
use Veloom\Settings\DashboardPage;
use Veloom\Settings\SettingsPage;
use Veloom\Settings\SettingsRepository;
use Veloom\Support\Container;
use Veloom\Transformers\BlockTransformer;
use Veloom\Transformers\CustomBlockMappingRegistry;
use Veloom\Transformers\MediaTransformer;
use Veloom\Transformers\MenuTransformer;
use Veloom\Transformers\PageTransformer;
use Veloom\Transformers\PostTransformer;
use Veloom\Transformers\SEOTransformer;
use Veloom\Transformers\TermTransformer;
use Veloom\Transformers\UserTransformer;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;
use Veloom\Webhooks\WebhookDispatcherV2;
use Veloom\Webhooks\WebhookEndpointHealthMonitor;
use Veloom\Webhooks\WebhookPayloadFactory;
use Veloom\Webhooks\ConditionalDeliveryEvaluator;
use Veloom\Webhooks\EventDeduplicator;
use Veloom\Webhooks\Subscriptions\SubscriptionFilter;
use Veloom\Webhooks\Subscriptions\WebhookSubscriptionRegistry;
use WP_Post;

/**
 * Free edition bootstrap.
 *
 * Registers only Free-tier services and hooks. BootstrapPremium extends
 * this class and adds Premium services on top without touching this file.
 *
 * Free features:
 *   - Core content API (Posts, Pages, CPTs, Taxonomies, Menus, Routes, Users, Site, Media, Revisions)
 *   - Gutenberg block transformer (all 40+ core blocks)
 *   - ACF + Yoast SEO integrations
 *   - Basic bearer token authentication (no scopes)
 *   - CORS policy
 *   - Anonymous rate limiting
 *   - Transient + Object cache (no Redis/Memcached)
 *   - ETag / Last-Modified conditional caching
 *   - Basic webhook (single endpoint, no subscriptions/conditions)
 *   - Transient SSE backend (basic realtime)
 *   - Live OpenAPI 3.1 spec
 *   - TypeScript SDK generator
 *   - XML/JSON sitemaps
 *   - Preview tokens + draft preview
 *   - Batch API
 *   - Settings API + Health endpoint
 *   - WP-CLI core commands
 */
class BootstrapFree
{
    protected Container $container;

    public function __construct(protected readonly string $pluginFile)
    {
        $this->container = new Container();
    }

    public function boot(): void
    {
        $this->registerServices();
        // i18n handbook recommends hooking load_plugin_textdomain() on 'init'
        // (not calling it directly in plugins_loaded) so it fires after the
        // locale is resolved, which is safer on Multisite and with some
        // caching plugins that override the locale late.
        add_action('init', [$this, 'loadTextDomain']);
        $this->registerAsyncWebhookHooks();

        /** @var SettingsPage $settingsPage */
        $settingsPage = $this->container->get(SettingsPage::class);
        $settingsPage->setDashboardPage($this->container->get(DashboardPage::class));
        /** @var Routes $routes */
        $routes = $this->container->get(Routes::class);
        /** @var RestPerformanceManager $restPerformance */
        $restPerformance = $this->container->get(RestPerformanceManager::class);

        add_action('admin_menu', [$settingsPage, 'registerMenu']);
        add_action('admin_init', [$settingsPage, 'registerSettings']);
        add_action('admin_enqueue_scripts', [$settingsPage, 'enqueueAssets']);
        add_action('admin_post_veloom_create_token', [$settingsPage, 'handleCreateToken']);
        add_action('admin_post_veloom_regenerate_preview_secret', [$settingsPage, 'handleRegeneratePreviewSecret']);
        add_action('admin_post_veloom_revoke_token', [$settingsPage, 'handleRevokeToken']);
        add_action('admin_post_veloom_send_test_webhook', [$settingsPage, 'handleSendTestWebhook']);
        add_action('admin_post_veloom_clear_webhook_log', [$settingsPage, 'handleClearWebhookLog']);
        add_action('admin_post_veloom_flush_cache', [$settingsPage, 'handleFlushCache']);
        add_action('rest_api_init', [$routes, 'register']);
        add_filter('rest_pre_dispatch', [$restPerformance, 'maybeInterceptRequest'], 10, 3);
        add_filter('rest_post_dispatch', [$restPerformance, 'filterResponse'], 10, 3);

        add_action('transition_post_status', [$this, 'handleStatusTransition'], 10, 3);
        add_action('save_post', [$this, 'handleContentUpdate'], 10, 3);
        add_action('before_delete_post', [$this, 'handleContentDeletion'], 10, 2);
        add_action('save_post', [$this, 'flushContentCache']);
        add_action('deleted_post', [$this, 'flushContentCache']);
        add_action('trashed_post', [$this, 'flushContentCache']);
        add_action('untrashed_post', [$this, 'flushContentCache']);
        // NOTE: clean_post_cache intentionally NOT hooked here — it fires on
        // every get_post() internally and would cause thundering herd on busy sites.
        add_action('updated_post_meta', [$this, 'handleSeoMetaUpdate'], 10, 4);
        add_action('added_post_meta', [$this, 'handleSeoMetaUpdate'], 10, 4);
        add_action('deleted_post_meta', [$this, 'handleSeoMetaDelete'], 10, 4);
        add_action('created_term', [$this, 'flushTermCaches'], 10, 3);
        add_action('edited_terms', [$this, 'flushTermCaches'], 10, 2);
        add_action('delete_term', [$this, 'flushTermCaches'], 10, 3);
        add_action('wp_update_nav_menu', [$this, 'handleMenuUpdate']);
        add_action('wp_delete_nav_menu', [$this, 'handleMenuDelete']);
        add_action('wp_update_nav_menu', [$this, 'flushMenuCache']);
        add_action('wp_delete_nav_menu', [$this, 'flushMenuCache']);
        add_action('switch_theme', [$this, 'flushAllCache']);
        // Priority 1: invalidate the in-memory settings cache FIRST so every
        // subsequent hook in this same request sees the freshly written values.
        add_action('update_option_veloom_settings', fn () => $this->container->get(SettingsRepository::class)->invalidate(), 1);
        add_action('update_option_veloom_settings', [$this, 'handleSettingsUpdate'], 10, 2);
        add_action('update_option_veloom_settings', [$this, 'flushAllCache']);
        add_action('update_option_blogname', [$this, 'flushSiteCache']);
        add_action('update_option_blogdescription', [$this, 'flushSiteCache']);
        add_action('update_option_site_icon', [$this, 'flushSiteCache']);
        add_action('profile_update', [$this, 'flushUserCache']);
        add_action('user_register', [$this, 'flushUserCache']);
        add_action('deleted_user', [$this, 'flushUserCache']);
        add_action('set_user_role', [$this, 'flushUserCache']);
        add_action('add_attachment', [$this, 'flushMediaCache']);
        add_action('edit_attachment', [$this, 'flushMediaCache']);
        add_action('delete_attachment', [$this, 'flushMediaCache']);

        // Basic realtime SSE (transient backend — Free tier).
        $settings = $this->container->get(SettingsRepository::class);
        if ($settings->isEnabled('enable_realtime')) {
            /** @var RealtimeEventDispatcher $dispatcher */
            $dispatcher = $this->container->get(RealtimeEventDispatcher::class);
            add_action('save_post', [$dispatcher, 'onSavePost'], 20, 3);
            add_action('before_delete_post', [$dispatcher, 'onDeletePost'], 20, 2);
            add_action('transition_post_status', [$dispatcher, 'onTransitionStatus'], 20, 3);
        }

        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            \WP_CLI::add_command('veloom', $this->container->get(Commands::class));
        }
    }

    public function loadTextDomain(): void
    {
        load_plugin_textdomain(
            'veloom',
            false,
            dirname(plugin_basename($this->pluginFile)) . '/languages'
        );
    }

    private function registerAsyncWebhookHooks(): void
    {
        $dispatcher = $this->container->get(WebhookDispatcher::class);
        add_action(WebhookDispatcher::HOOK_DELIVER, static fn (...$a) => $dispatcher->runScheduled(WebhookDispatcher::HOOK_DELIVER, $a), 10, 4);
        add_action(WebhookDispatcher::HOOK_RETRY, static fn (...$a) => $dispatcher->runScheduled(WebhookDispatcher::HOOK_RETRY, $a), 10, 4);
    }

    // ------------------------------------------------------------------
    // Cache flush helpers (identical to original Bootstrap)
    // ------------------------------------------------------------------

    public function flushContentCache(int|WP_Post|null $postIdOrPost = null): void
    {
        // Resolve post ID from the various argument shapes WP hooks pass.
        $postId = null;
        if ($postIdOrPost instanceof WP_Post) {
            $postId = (int) $postIdOrPost->ID;
        } elseif (is_int($postIdOrPost)) {
            $postId = $postIdOrPost;
        } elseif (is_string($postIdOrPost) && $postIdOrPost !== '' && ctype_digit($postIdOrPost)) {
            $postId = (int) $postIdOrPost;
        }

        // Skip autosaves and revisions — these fire save_post too but don't
        // represent real content changes that should bust the cache.
        if ($postId !== null && (wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false)) {
            return;
        }

        // Include route/SEO/OpenAPI caches so stale API index, SEO data, and
        // OpenAPI docs are busted whenever post content changes. These were
        // present in the original Bootstrap.php but were accidentally omitted
        // when BootstrapFree was extracted from it.
        $tags = ['posts:collection', 'pages:collection', 'routes:collection', 'seo:collection', 'openapi:collection'];
        if ($postId !== null && $postId > 0) {
            $tags[] = 'posts:item:' . $postId;
            $tags[] = 'pages:item:' . $postId;
        }

        $this->container->get(CacheManager::class)->invalidateTags($tags);
    }

    public function flushMenuCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['menus:collection', 'routes:collection', 'openapi:collection']);
    }
    public function flushAllCache(): void
    {
        $this->container->get(CacheManager::class)->flushAll();
    }
    public function flushSiteCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['site:collection', 'openapi:collection', 'sdk:collection']);
    }
    public function flushUserCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['users:collection', 'posts:collection', 'pages:collection']);
    }
    public function flushTaxonomyCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['taxonomies:collection', 'site:collection', 'routes:collection', 'openapi:collection']);
    }
    public function flushMediaCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['media:collection', 'posts:collection', 'pages:collection', 'openapi:collection']);
    }

    /**
     * Flush caches affected by a term change.
     *
     * Hook signatures:
     *   created_term (term_id, tt_id, taxonomy)  → args 0 and 2
     *   edited_terms (term_id, taxonomy)           → args 0 and 1
     *   delete_term  (term_id, tt_id, taxonomy, …) → args 0 and 2
     *
     * Scoped invalidation: only blow `openapi:collection` and `routes:collection`
     * when the changed taxonomy is publicly queryable, and only bust
     * `posts:collection` when the term actually has assigned content.
     *
     * @param int    $termId   Term ID.
     * @param mixed  $arg2     tt_id (created_term/delete_term) or taxonomy (edited_terms).
     * @param string $taxonomy Taxonomy slug (created_term/delete_term only).
     */
    public function flushTermCaches(int $termId = 0, mixed $arg2 = '', string $taxonomy = ''): void
    {
        // Normalise taxonomy: edited_terms passes it as $arg2, the others as $taxonomy.
        $resolvedTaxonomy = ($taxonomy !== '') ? $taxonomy : (is_string($arg2) ? $arg2 : '');

        $cache = $this->container->get(CacheManager::class);

        // Always invalidate taxonomy + SEO.
        $tags = ['taxonomies:collection', 'seo:collection'];

        // Only bust route/OpenAPI when the taxonomy is publicly queryable.
        $isPublic = false;
        if ($resolvedTaxonomy !== '') {
            $taxObj   = get_taxonomy($resolvedTaxonomy);
            $isPublic = ($taxObj instanceof \WP_Taxonomy) && ! empty($taxObj->public);
        }

        if ($isPublic || $resolvedTaxonomy === '') {
            $tags[] = 'routes:collection';
            $tags[] = 'openapi:collection';
            $tags[] = 'site:collection';
        }

        // Bust posts/pages only when the term has assigned content.
        $hasContent = false;
        if ($termId > 0 && $resolvedTaxonomy !== '') {
            // BUG-8 FIX: get_term() can return WP_Error (e.g. when the taxonomy
            // is not yet registered). Only read ->count on a real WP_Term object.
            $termObj    = get_term($termId, $resolvedTaxonomy);
            $hasContent = ($termObj instanceof \WP_Term) && ((int) $termObj->count > 0);
        }

        if ($hasContent || $termId === 0) {
            $tags[] = 'posts:collection';
            $tags[] = 'pages:collection';
        }

        $cache->invalidateTags(array_values(array_unique($tags)));
    }

    /**
     * Handle the "Flush All Cache" button from the Cache Health dashboard tab.
     */
    public function handleFlushCache(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        check_admin_referer('veloom_flush_cache');
        $this->container->get(CacheManager::class)->flushAll();

        wp_safe_redirect(admin_url('admin.php?page=veloom-cache&flushed=1'));
        exit;
    }

    // ------------------------------------------------------------------
    // Webhook event dispatchers (identical to original Bootstrap)
    // ------------------------------------------------------------------

    public function handleStatusTransition(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        if ($this->isSkippablePost((int) $post->ID)) {
            return;
        }
        if ($newStatus === 'publish' && $oldStatus !== 'publish' && $this->shouldDispatchForPost($post)) {
            $this->dispatchWebhook('content_published', ['resource' => $this->postResource($post), 'meta' => ['oldStatus' => $oldStatus, 'newStatus' => $newStatus]]);
        }
    }

    public function handleContentUpdate(int $postId, WP_Post $post, bool $update): void
    {
        if (! $update || $this->isSkippablePost($postId) || ! $this->shouldDispatchForPost($post)) {
            return;
        }
        $this->dispatchWebhook('content_updated', ['resource' => $this->postResource($post), 'meta' => ['postId' => $postId]]);
    }

    public function handleContentDeletion(int $postId, WP_Post $post): void
    {
        if ($this->isSkippablePost($postId) || ! $this->shouldDispatchForPost($post)) {
            return;
        }
        $this->dispatchWebhook('content_deleted', ['resource' => $this->postResource($post), 'meta' => ['postId' => $postId]]);
    }

    public function handleMenuUpdate(int $menuId): void
    {
        $this->dispatchWebhook('menu_updated', ['resource' => ['type' => 'menu', 'id' => $menuId], 'meta' => ['action' => 'updated']]);
    }
    public function handleMenuDelete(int $menuId): void
    {
        $this->dispatchWebhook('menu_deleted', ['resource' => ['type' => 'menu', 'id' => $menuId], 'meta' => ['action' => 'deleted']]);
    }

    public function handleSettingsUpdate(mixed $oldValue, array $value): void
    {
        // $oldValue is false when the option is saved for the first time.
        if (! is_array($oldValue)) {
            $oldValue = [];
        }
        $this->dispatchWebhook('settings_updated', [
            'resource' => ['type' => 'settings', 'id' => SettingsRepository::OPTION_NAME],
            'meta'     => ['changedKeys' => array_values(array_keys(array_diff_assoc($value, $oldValue)))],
        ]);
    }

    public function handleSeoMetaUpdate(int $metaId, int $postId, string $metaKey, mixed $metaValue): void
    {
        unset($metaId, $metaValue);
        if (! $this->isSeoMetaKey($metaKey)) {
            return;
        }
        $post = get_post($postId);
        if (! $post instanceof WP_Post || ! $this->shouldDispatchForPost($post)) {
            return;
        }
        $this->dispatchWebhook('seo_updated', ['resource' => $this->postResource($post), 'meta' => ['metaKey' => $metaKey, 'action' => 'updated']]);
    }

    public function handleSeoMetaDelete(array $metaIds, int $postId, string $metaKey, mixed $metaValue): void
    {
        unset($metaIds, $metaValue);
        if (! $this->isSeoMetaKey($metaKey)) {
            return;
        }
        $post = get_post($postId);
        if (! $post instanceof WP_Post || ! $this->shouldDispatchForPost($post)) {
            return;
        }
        $this->dispatchWebhook('seo_updated', ['resource' => $this->postResource($post), 'meta' => ['metaKey' => $metaKey, 'action' => 'deleted']]);
    }

    // ------------------------------------------------------------------
    // Service registration — Free tier only
    // ------------------------------------------------------------------

    /**
     * ARCHITECTURE FIX A-2: registerServices() is split into logical sub-methods.
     *
     * Previously a 150-line monolith, it now reads like a dependency graph.
     * Each sub-method is overridable by BootstrapPremium without copy-pasting
     * the whole block. Order matters: each group may depend on the previous.
     */
    protected function registerServices(): void
    {
        $this->registerCoreServices();
        $this->registerWebhookServices();
        $this->registerRealtimeServices();
        $this->registerTransformerServices();
        $this->registerOpenApiServices();
        $this->registerMiddlewareServices();
        $this->registerAdminServices();
        $this->registerControllerServices();
        $this->registerRoutes();
    }

    /**
     * Core: settings, cache, tokens, logger, auth policy.
     */
    protected function registerCoreServices(): void
    {
        $c = $this->container;

        $c->singleton(SettingsRepository::class, static fn () => new SettingsRepository());
        $c->singleton(CacheManager::class, fn ($c) => new CacheManager(null, $c->get(SettingsRepository::class)));
        $c->singleton(TokenManager::class, static fn () => new TokenManager());
        $c->singleton(JwtRevocationList::class, static fn () => new JwtRevocationList());
        $c->singleton(RoutePermissionPolicy::class, fn ($c) => new RoutePermissionPolicy($c->get(SettingsRepository::class)));
        $c->singleton(\Veloom\Support\LoggerInterface::class, static fn () => new \Veloom\Support\WpDebugLogger('[veloom]'));
    }

    /**
     * Webhook platform: payload factory, delivery log, subscriptions, dispatcher.
     */
    protected function registerWebhookServices(): void
    {
        $c = $this->container;

        $c->singleton(WebhookPayloadFactory::class, static fn () => new WebhookPayloadFactory());
        $c->singleton(WebhookDeliveryLog::class, fn ($c) => new WebhookDeliveryLog($c->get(SettingsRepository::class)));
        $c->singleton(WebhookSubscriptionRegistry::class, fn ($c) => new WebhookSubscriptionRegistry($c->get(SettingsRepository::class)));
        $c->singleton(SubscriptionFilter::class, static fn () => new SubscriptionFilter());
        $c->singleton(ConditionalDeliveryEvaluator::class, static fn () => new ConditionalDeliveryEvaluator());
        $c->singleton(EventDeduplicator::class, static fn () => new EventDeduplicator());
        $c->singleton(WebhookEndpointHealthMonitor::class, static fn () => new WebhookEndpointHealthMonitor());
        $c->singleton(WebhookDispatcher::class, fn ($c) => new WebhookDispatcherV2(
            $c->get(SettingsRepository::class),
            $c->get(WebhookPayloadFactory::class),
            $c->get(WebhookDeliveryLog::class),
            $c->get(WebhookSubscriptionRegistry::class),
            $c->get(SubscriptionFilter::class),
            $c->get(ConditionalDeliveryEvaluator::class),
            $c->get(EventDeduplicator::class),
            $c->get(WebhookEndpointHealthMonitor::class),
        ));
    }

    /**
     * Realtime SSE: emitter, backend, channel registry, event dispatcher.
     * Free tier: transient backend only. Premium overrides SseBackendInterface.
     */
    protected function registerRealtimeServices(): void
    {
        $c = $this->container;

        $c->singleton(PreviewTokenCodec::class, static fn () => new PreviewTokenCodec());
        $c->singleton(PreviewManager::class, fn ($c) => new PreviewManager(
            $c->get(SettingsRepository::class),
            $c->get(PreviewTokenCodec::class)
        ));
        $c->singleton(SseEmitter::class, static fn () => new SseEmitter());
        $c->singleton(SseBackendInterface::class, static fn () => new TransientSseBackend());
        $c->singleton(ChannelRegistry::class, fn ($c) => new ChannelRegistry($c->get(SseBackendInterface::class)));
        $c->singleton(RealtimeManager::class, fn ($c) => new RealtimeManager(
            $c->get(SettingsRepository::class),
            $c->get(SseEmitter::class),
            $c->get(SseBackendInterface::class),
            $c->get(ChannelRegistry::class),
        ));
        $c->singleton(RealtimeEventDispatcher::class, fn ($c) => new RealtimeEventDispatcher(
            $c->get(RealtimeManager::class),
            $c->get(SettingsRepository::class),
        ));
    }

    /**
     * Transformers: block, fields, SEO, multilingual, content transformers.
     * Free tier: ACF + Yoast only. Premium overrides field/SEO provider registries.
     */
    protected function registerTransformerServices(): void
    {
        $c = $this->container;

        $c->singleton(CustomBlockMappingRegistry::class, static function () {
            $registry = new CustomBlockMappingRegistry();
            if (function_exists('apply_filters')) {
                $mappings = apply_filters('veloom/custom_block_mappings', []);
                if (is_array($mappings)) {
                    $registry->registerMany($mappings);
                }
            }
            return $registry;
        });
        $c->singleton(BlockTransformer::class, fn ($c) => new BlockTransformer(
            $c->get(CustomBlockMappingRegistry::class)
        ));

        // Field providers — Free: ACF only.
        $c->singleton(FieldValueNormalizer::class, static fn () => new FieldValueNormalizer());
        $c->singleton(AcfFieldProvider::class, fn ($c) => new AcfFieldProvider(
            $c->get(SettingsRepository::class),
            $c->get(FieldValueNormalizer::class)
        ));
        $c->singleton(FieldProviderRegistry::class, fn ($c) => new FieldProviderRegistry([
            $c->get(AcfFieldProvider::class),
        ]));

        // SEO providers — Free: Yoast only.
        $c->singleton(SeoProviderRegistry::class, static fn () => new SeoProviderRegistry([new YoastSeoProvider()]));
        $c->singleton(SEOTransformer::class, fn ($c) => new SEOTransformer(
            $c->get(SettingsRepository::class),
            $c->get(SeoProviderRegistry::class)
        ));

        // Multilingual — disabled in Free (empty registry).
        $c->singleton(MultilingualProviderRegistry::class, static fn () => new MultilingualProviderRegistry([]));

        $c->singleton(UserTransformer::class, static fn () => new UserTransformer());
        $c->singleton(TermTransformer::class, static fn () => new TermTransformer());
        $c->singleton(MediaTransformer::class, static fn () => new MediaTransformer());
        $c->singleton(MenuTransformer::class, static fn () => new MenuTransformer());
        $c->singleton(PostTransformer::class, fn ($c) => new PostTransformer(
            $c->get(BlockTransformer::class),
            $c->get(SEOTransformer::class),
            $c->get(FieldProviderRegistry::class),
            $c->get(UserTransformer::class),
            $c->get(MultilingualProviderRegistry::class),
        ));
        $c->singleton(PageTransformer::class, fn ($c) => new PageTransformer(
            $c->get(BlockTransformer::class),
            $c->get(SEOTransformer::class),
            $c->get(FieldProviderRegistry::class),
            $c->get(UserTransformer::class),
            $c->get(MultilingualProviderRegistry::class),
        ));
    }

    /**
     * OpenAPI spec generator and TypeScript SDK.
     */
    protected function registerOpenApiServices(): void
    {
        $c = $this->container;

        $c->singleton(SchemaBuilder::class, static fn () => new SchemaBuilder());
        $c->singleton(Generator::class, fn ($c) => new Generator(
            $c->get(SettingsRepository::class),
            $c->get(SchemaBuilder::class)
        ));
        $c->singleton(TypeScriptSdkGenerator::class, static fn () => new TypeScriptSdkGenerator());
    }

    /**
     * HTTP middleware: rate limiter, CORS policy, performance manager, authenticator.
     */
    protected function registerMiddlewareServices(): void
    {
        $c = $this->container;

        $c->singleton(RateLimiter::class, static fn () => new RateLimiter());
        $c->singleton(CorsPolicy::class, fn ($c) => new CorsPolicy($c->get(SettingsRepository::class)));
        $c->singleton(RestPerformanceManager::class, fn ($c) => new RestPerformanceManager(
            $c->get(SettingsRepository::class),
            $c->get(RateLimiter::class),
            $c->get(CorsPolicy::class),
        ));
        $c->singleton(BearerTokenAuthenticator::class, fn ($c) => new BearerTokenAuthenticator(
            $c->get(TokenManager::class),
            $c->get(SettingsRepository::class),
            $c->get(RateLimiter::class),
            $c->get(RestPerformanceManager::class),
        ));
    }

    /**
     * Admin UI: settings page and dashboard page.
     */
    protected function registerAdminServices(): void
    {
        $c = $this->container;

        $c->singleton(SettingsPage::class, fn ($c) => new SettingsPage(
            $c->get(SettingsRepository::class),
            $c->get(TokenManager::class),
            $c->get(PreviewManager::class),
            $c->get(WebhookDispatcher::class),
            $c->get(WebhookDeliveryLog::class),
            $c->get(CacheManager::class),
        ));
        $c->singleton(DashboardPage::class, fn ($c) => new DashboardPage(
            null, // AuditLog — Premium only; null in Free edition.
            null, // MetricsCollector — Premium only; null in Free edition.
            $c->get(CacheManager::class),
            $c->get(SettingsRepository::class),
        ));
    }

    /**
     * REST API controllers (Free set) and WP-CLI command.
     */
    protected function registerControllerServices(): void
    {
        $c = $this->container;

        $c->singleton(BatchController::class, fn ($c) => new BatchController($c->get(SettingsRepository::class), $c->get(CacheManager::class)));
        $c->singleton(PostsController::class, fn ($c) => new PostsController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(PostTransformer::class)));
        $c->singleton(PagesController::class, fn ($c) => new PagesController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(PageTransformer::class)));
        $c->singleton(PreviewController::class, fn ($c) => new PreviewController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(PreviewManager::class),
            $c->get(PostTransformer::class),
            $c->get(PageTransformer::class)
        ));
        $c->singleton(PreviewTokensController::class, fn ($c) => new PreviewTokensController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(PreviewManager::class)));
        $c->singleton(MenusController::class, fn ($c) => new MenusController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(MenuTransformer::class)));
        $c->singleton(RoutesController::class, fn ($c) => new RoutesController($c->get(SettingsRepository::class), $c->get(CacheManager::class)));
        $c->singleton(SeoController::class, fn ($c) => new SeoController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(SEOTransformer::class)));
        $c->singleton(SiteController::class, fn ($c) => new SiteController($c->get(SettingsRepository::class), $c->get(CacheManager::class)));
        $c->singleton(TaxonomiesController::class, fn ($c) => new TaxonomiesController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(TermTransformer::class)));
        $c->singleton(MediaController::class, fn ($c) => new MediaController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(MediaTransformer::class)));
        $c->singleton(UsersController::class, fn ($c) => new UsersController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(UserTransformer::class)));
        $c->singleton(OpenApiController::class, fn ($c) => new OpenApiController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(Generator::class)));
        $c->singleton(SettingsController::class, fn ($c) => new SettingsController($c->get(SettingsRepository::class), $c->get(CacheManager::class)));
        $c->singleton(TypeScriptSdkController::class, fn ($c) => new TypeScriptSdkController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(Generator::class),
            $c->get(TypeScriptSdkGenerator::class)
        ));
        $c->singleton(WebhookController::class, fn ($c) => new WebhookController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(WebhookDeliveryLog::class),
            $c->get(WebhookDispatcher::class)
        ));
        $c->singleton(\Veloom\Webhooks\InboundWebhookRouter::class, fn ($c) => new \Veloom\Webhooks\InboundWebhookRouter(
            $c->get(SettingsRepository::class),
        ));
        $c->singleton(InboundWebhookController::class, fn ($c) => new InboundWebhookController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\Webhooks\InboundWebhookRouter::class),
        ));
        $c->singleton(LanguagesController::class, fn ($c) => new LanguagesController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(MultilingualProviderRegistry::class)));
        $c->singleton(RevisionsController::class, fn ($c) => new RevisionsController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(PostTransformer::class)));
        $c->singleton(SitemapController::class, fn ($c) => new SitemapController($c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(MultilingualProviderRegistry::class)));
        $c->singleton(HealthController::class, fn ($c) => new HealthController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(TokenManager::class),
            $c->get(WebhookDeliveryLog::class),
            $c->get(Generator::class),
            null,
            null
        ));
        $c->singleton(Commands::class, fn ($c) => new Commands(
            $c->get(CacheManager::class),
            $c->get(TokenManager::class),
            $c->get(Generator::class),
            $c->get(TypeScriptSdkGenerator::class),
            $c->get(WebhookDispatcher::class),
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
        ));
    }

    /**
     * Route registration — wires Free controllers into the REST API.
     */
    protected function registerRoutes(): void
    {
        $c = $this->container;

        $c->singleton(Routes::class, fn ($c) => new Routes(
            $this->freeControllers($c),
            $c->get(BearerTokenAuthenticator::class),
            null, // No license manager in Free edition.
            null, // No scope validator in Free edition.
            null, // No free-controllers split needed in Free.
            null, // No MultiTenantManager in Free edition.
        ));
    }

    /**
     * Returns the ordered list of Free-tier controllers.
     * Overridden in BootstrapPremium to append premium controllers.
     *
     * @return array<int, object>
     */
    protected function freeControllers(Container $c): array
    {
        return [
            $c->get(BatchController::class),
            $c->get(PostsController::class),
            $c->get(PagesController::class),
            $c->get(PreviewController::class),
            $c->get(PreviewTokensController::class),
            $c->get(MenusController::class),
            $c->get(RoutesController::class),
            $c->get(SeoController::class),
            $c->get(SiteController::class),
            $c->get(TaxonomiesController::class),
            $c->get(MediaController::class),
            $c->get(UsersController::class),
            $c->get(OpenApiController::class),
            $c->get(SettingsController::class),
            $c->get(TypeScriptSdkController::class),
            $c->get(WebhookController::class),
            $c->get(InboundWebhookController::class),
            $c->get(LanguagesController::class),
            $c->get(RevisionsController::class),
            $c->get(SitemapController::class),
            $c->get(HealthController::class),
        ];
    }

    // ------------------------------------------------------------------
    // Private helpers (shared with BootstrapPremium via inheritance)
    // ------------------------------------------------------------------

    private function dispatchWebhook(string $event, array $context): void
    {
        $this->container->get(WebhookDispatcher::class)->dispatch($event, $context);
    }

    private function isSkippablePost(int $postId): bool
    {
        return wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false;
    }

    private function shouldDispatchForPost(WP_Post $post): bool
    {
        if (in_array($post->post_type, ['attachment', 'revision', 'nav_menu_item'], true)) {
            return false;
        }

        $settings = $this->container->get(SettingsRepository::class);

        if ($post->post_type === 'page') {
            return $settings->isEnabled('enable_pages');
        }

        $allowedTypes = $settings->get('exposed_post_types', ['post']);
        $allowedTypes = is_array($allowedTypes) ? $allowedTypes : ['post'];
        if (! $settings->isEnabled('enable_custom_post_types')) {
            $allowedTypes = ['post'];
        }
        return in_array($post->post_type, $allowedTypes, true);
    }

    private function postResource(WP_Post $post): array
    {
        return [
            'type'   => (string) $post->post_type,
            'id'     => (int) $post->ID,
            'slug'   => (string) $post->post_name,
            'status' => (string) $post->post_status,
            'url'    => function_exists('get_permalink') ? (string) get_permalink($post) : '',
        ];
    }

    private function isSeoMetaKey(string $metaKey): bool
    {
        $prefixes = apply_filters('veloom/seo_meta_prefixes', ['_yoast_wpseo_', 'rank_math_', '_rank_math_', '_aioseo_', '_seopress_']);
        if (! is_array($prefixes)) {
            return false;
        }
        foreach ($prefixes as $prefix) {
            if ((string) $prefix !== '' && str_starts_with($metaKey, (string) $prefix)) {
                return true;
            }
        }
        return false;
    }
}
