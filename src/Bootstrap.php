<?php

declare(strict_types=1);

namespace Veloom;

use Veloom\API\Controllers\BatchController;
use Veloom\API\Controllers\GraphQLController;
use Veloom\API\Controllers\HealthController;
use Veloom\API\Controllers\LanguagesController;
use Veloom\API\Controllers\MediaController;
use Veloom\API\Controllers\MediaOptimizationController;
use Veloom\API\Controllers\MenusController;
use Veloom\API\Controllers\ObservabilityController;
use Veloom\API\Controllers\OpenApiController;
use Veloom\API\Controllers\PagesController;
use Veloom\API\Controllers\PreviewController;
use Veloom\API\Controllers\PreviewTokensController;
use Veloom\API\Controllers\PostsController;
use Veloom\API\Controllers\RevisionsController;
use Veloom\API\Controllers\RoutesController;
use Veloom\API\Controllers\SeoController;
use Veloom\API\Controllers\SiteController;
use Veloom\API\Controllers\SitemapController;
use Veloom\API\Controllers\TaxonomiesController;
use Veloom\API\Controllers\SdkEcosystemController;
use Veloom\API\Controllers\TypeScriptSdkController;
use Veloom\API\Controllers\UsersController;
use Veloom\API\Controllers\RealtimeController;
use Veloom\API\Controllers\SettingsController;
use Veloom\API\Controllers\WebhookController;
use Veloom\CLI\Commands;
use Veloom\Realtime\ChannelRegistry;
use Veloom\Realtime\RedisPubSubBackend;
use Veloom\Realtime\RealtimeEventDispatcher;
use Veloom\Realtime\RealtimeManager;
use Veloom\Realtime\SseBackendInterface;
use Veloom\Realtime\SseEmitter;
use Veloom\Realtime\TransientSseBackend;
use Veloom\GraphQL\GraphQLManager;
use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\Multilingual\Providers\PolylangProvider;
use Veloom\Multilingual\Providers\WpmlProvider;
use Veloom\API\Middleware\BearerTokenAuthenticator;
use Veloom\API\Middleware\CorsPolicy;
use Veloom\API\Middleware\RateLimiter;
use Veloom\API\Middleware\RestPerformanceManager;
use Veloom\API\Routes;
use Veloom\Auth\AuditLog;
use Veloom\Auth\IpAccessControl;
use Veloom\Auth\JwtAuthenticator;
use Veloom\Auth\MultiTenantManager;
use Veloom\Auth\RoutePermissionPolicy;
use Veloom\Auth\TokenManager;
use Veloom\Auth\TokenScope;
use Veloom\Auth\TokenScopeValidator;
use Veloom\Cache\CacheManager;
use Veloom\Fields\AcfFieldProvider;
use Veloom\Fields\CarbonFieldsProvider;
use Veloom\Fields\Cmb2Provider;
use Veloom\Fields\FieldmanagerFieldProvider;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Fields\FieldValueNormalizer;
use Veloom\Fields\MetaBoxProvider;
use Veloom\Fields\PodsFieldProvider;
use Veloom\Observability\EdgeWorkerDocGenerator;
use Veloom\Observability\MetricsCollector;
use Veloom\Observability\RequestCoalescer;
use Veloom\Observability\Tracer;
use Veloom\OpenAPI\Generator;
use Veloom\OpenAPI\SchemaBuilder;
use Veloom\Preview\PreviewManager;
use Veloom\Preview\PreviewTokenCodec;
use Veloom\SDK\AstroIntegrationGenerator;
use Veloom\SDK\BlockPreviewRenderer;
use Veloom\SDK\NextjsIntegrationGenerator;
use Veloom\SDK\NpmSdkPublisher;
use Veloom\SDK\NuxtModuleGenerator;
use Veloom\SDK\ReactHooksGenerator;
use Veloom\SDK\TypeScriptSdkGenerator;
use Veloom\SDK\ZodSchemaGenerator;
use Veloom\SEO\Providers\AioSeoProvider;
use Veloom\SEO\Providers\RankMathSeoProvider;
use Veloom\SEO\Providers\SeoPressSeoProvider;
use Veloom\SEO\Providers\YoastSeoProvider;
use Veloom\SEO\SeoProviderRegistry;
use Veloom\Settings\SettingsPage;
use Veloom\Settings\SettingsRepository;
use Veloom\Support\Container;
use Veloom\Transformers\BlockTransformer;
use Veloom\Transformers\CustomBlockMappingRegistry;
use Veloom\Media\BlurhashGenerator;
use Veloom\Media\CdnUrlRewriter;
use Veloom\Media\ImageTransformer;
use Veloom\Media\SrcsetGenerator;
use Veloom\Media\SvgSanitizer;
use Veloom\Media\VideoMetadataExtractor;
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

final class Bootstrap
{
    private Container $container;

    /**
     * @deprecated since v1.6.5 — use BootstrapFree or BootstrapPremium instead.
     * @internal   This class is an implementation detail of the veloom plugin.
     *             Third-party code must not depend on it. It will be removed in v2.0.
     *
     * Milestone: remove this class in v2.0 (tracked in docs/product/ROADMAP.md).
     * All known usages inside the plugin already use BootstrapFree/BootstrapPremium.
     */
    public function __construct(private readonly string $pluginFile)
    {
        // @deprecated since v1.6.5 — use BootstrapFree or BootstrapPremium instead.
        // This class will be removed in v2.0. Third-party code should migrate.
        trigger_error(
            'Veloom\Bootstrap is deprecated since v1.6.5 and will be removed in v2.0. Use Veloom\BootstrapFree or Veloom\BootstrapPremium instead.',
            E_USER_DEPRECATED
        );

        $this->container = new Container();
    }

    public function boot(): void
    {
        $this->registerServices();
        add_action('init', [$this, 'loadTextDomain']);
        $this->registerAsyncWebhookHooks();

        /** @var SettingsPage $settingsPage */
        $settingsPage = $this->container->get(SettingsPage::class);
        $settingsPage->setDashboardPage($this->container->get(\Veloom\Settings\DashboardPage::class));

        /** @var Routes $routes */
        $routes = $this->container->get(Routes::class);

        /** @var RestPerformanceManager $restPerformance */
        $restPerformance = $this->container->get(RestPerformanceManager::class);

        add_action('admin_menu', [$settingsPage, 'registerMenu']);
        add_action('admin_init', [$settingsPage, 'registerSettings']);
        add_action('admin_post_veloom_create_token', [$settingsPage, 'handleCreateToken']);
        add_action('admin_post_veloom_regenerate_preview_secret', [$settingsPage, 'handleRegeneratePreviewSecret']);
        add_action('admin_post_veloom_revoke_token', [$settingsPage, 'handleRevokeToken']);
        add_action('admin_post_veloom_send_test_webhook', [$settingsPage, 'handleSendTestWebhook']);
        add_action('admin_post_veloom_clear_webhook_log', [$settingsPage, 'handleClearWebhookLog']);
        add_action('admin_post_veloom_flush_cache', [$this, 'handleFlushCache']);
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
        // NOTE: clean_post_cache intentionally NOT hooked — it fires on every
        // internal get_post() call and would cause thundering-herd cache flushes
        // on busy sites. Use save_post / deleted_post / trashed_post instead.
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
        // BUG-9 FIX: Invalidate the in-memory settings cache at priority 1 so every
        // subsequent handler on update_option_veloom_settings receives fresh values.
        // Without this, handleSettingsUpdate (priority 10) and flushAllCache would
        // read stale cached settings for the duration of the request.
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

        // Real-time SSE event hooks.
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

        add_action(
            WebhookDispatcher::HOOK_DELIVER,
            static function (...$args) use ($dispatcher): void {
                $dispatcher->runScheduled(WebhookDispatcher::HOOK_DELIVER, $args);
            },
            10,
            4
        );

        add_action(
            WebhookDispatcher::HOOK_RETRY,
            static function (...$args) use ($dispatcher): void {
                $dispatcher->runScheduled(WebhookDispatcher::HOOK_RETRY, $args);
            },
            10,
            4
        );
    }

    public function flushContentCache(int|WP_Post|null $postIdOrPost = null): void
    {
        $cache = $this->container->get(CacheManager::class);
        $tags = ['posts:collection', 'pages:collection', 'routes:collection', 'seo:collection', 'openapi:collection'];

        $postId = null;

        if ($postIdOrPost instanceof WP_Post) {
            $postId = (int) $postIdOrPost->ID;
        } elseif (is_int($postIdOrPost)) {
            $postId = $postIdOrPost;
        } elseif (is_string($postIdOrPost) && $postIdOrPost !== '' && ctype_digit($postIdOrPost)) {
            $postId = (int) $postIdOrPost;
        }

        if ($postId !== null && $postId > 0) {
            $tags[] = 'posts:item:' . $postId;
            $tags[] = 'pages:item:' . $postId;
        }

        $cache->invalidateTags($tags);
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

    public function flushMediaCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['media:collection', 'posts:collection', 'pages:collection', 'openapi:collection']);
    }

    public function handleFlushCache(): void
    {
        if (! function_exists('current_user_can') || ! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }

        check_admin_referer('veloom_flush_cache');
        $this->container->get(CacheManager::class)->flushAll();

        wp_safe_redirect(admin_url('admin.php?page=veloom-cache&flushed=1'));
        exit;
    }

    private function registerServices(): void
    {
        $this->container->singleton(SettingsRepository::class, static fn (): SettingsRepository => new SettingsRepository());
        $this->container->singleton(
            CacheManager::class,
            fn (Container $container): CacheManager => new CacheManager(null, $container->get(SettingsRepository::class))
        );
        $this->container->singleton(TokenManager::class, static fn (): TokenManager => new TokenManager());
        // BUG-1 FIX: Pass JwtRevocationList so JWT revocation is enforced here
        // just as it is in BootstrapFree / BootstrapPremium.
        $this->container->singleton(\Veloom\Auth\JwtRevocationList::class, static fn (): \Veloom\Auth\JwtRevocationList => new \Veloom\Auth\JwtRevocationList());
        $this->container->singleton(
            JwtAuthenticator::class,
            fn (Container $container): JwtAuthenticator => new JwtAuthenticator(
                $container->get(SettingsRepository::class),
                $container->get(\Veloom\Auth\JwtRevocationList::class),
            )
        );
        $this->container->singleton(
            TokenScopeValidator::class,
            fn (Container $container): TokenScopeValidator => new TokenScopeValidator(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            RoutePermissionPolicy::class,
            fn (Container $container): RoutePermissionPolicy => new RoutePermissionPolicy(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            IpAccessControl::class,
            fn (Container $container): IpAccessControl => new IpAccessControl(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            AuditLog::class,
            fn (Container $container): AuditLog => new AuditLog(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            MultiTenantManager::class,
            fn (Container $container): MultiTenantManager => new MultiTenantManager(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(WebhookPayloadFactory::class, static fn (): WebhookPayloadFactory => new WebhookPayloadFactory());
        $this->container->singleton(
            WebhookDeliveryLog::class,
            fn (Container $container): WebhookDeliveryLog => new WebhookDeliveryLog(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            WebhookSubscriptionRegistry::class,
            fn (Container $container): WebhookSubscriptionRegistry => new WebhookSubscriptionRegistry(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(SubscriptionFilter::class, static fn (): SubscriptionFilter => new SubscriptionFilter());
        $this->container->singleton(ConditionalDeliveryEvaluator::class, static fn (): ConditionalDeliveryEvaluator => new ConditionalDeliveryEvaluator());
        $this->container->singleton(EventDeduplicator::class, static fn (): EventDeduplicator => new EventDeduplicator());
        $this->container->singleton(WebhookEndpointHealthMonitor::class, static fn (): WebhookEndpointHealthMonitor => new WebhookEndpointHealthMonitor());
        $this->container->singleton(
            WebhookDispatcher::class,
            fn (Container $container): WebhookDispatcherV2 => new WebhookDispatcherV2(
                $container->get(SettingsRepository::class),
                $container->get(WebhookPayloadFactory::class),
                $container->get(WebhookDeliveryLog::class),
                $container->get(WebhookSubscriptionRegistry::class),
                $container->get(SubscriptionFilter::class),
                $container->get(ConditionalDeliveryEvaluator::class),
                $container->get(EventDeduplicator::class),
                $container->get(WebhookEndpointHealthMonitor::class),
            )
        );
        $this->container->singleton(PreviewTokenCodec::class, static fn (): PreviewTokenCodec => new PreviewTokenCodec());
        $this->container->singleton(SseEmitter::class, static fn (): SseEmitter => new SseEmitter());
        $this->container->singleton(
            SseBackendInterface::class,
            fn (Container $container): SseBackendInterface => $this->resolveSseBackend($container)
        );
        $this->container->singleton(
            ChannelRegistry::class,
            fn (Container $container): ChannelRegistry => new ChannelRegistry(
                $container->get(SseBackendInterface::class)
            )
        );
        $this->container->singleton(
            RealtimeManager::class,
            fn (Container $container): RealtimeManager => new RealtimeManager(
                $container->get(SettingsRepository::class),
                $container->get(SseEmitter::class),
                $container->get(SseBackendInterface::class),
                $container->get(ChannelRegistry::class),
            )
        );
        $this->container->singleton(
            RealtimeEventDispatcher::class,
            fn (Container $container): RealtimeEventDispatcher => new RealtimeEventDispatcher(
                $container->get(RealtimeManager::class),
                $container->get(SettingsRepository::class),
            )
        );
        $this->container->singleton(
            PreviewManager::class,
            fn (Container $container): PreviewManager => new PreviewManager(
                $container->get(SettingsRepository::class),
                $container->get(PreviewTokenCodec::class)
            )
        );
        $this->container->singleton(
            CustomBlockMappingRegistry::class,
            static function (): CustomBlockMappingRegistry {
                $registry = new CustomBlockMappingRegistry();

                if (function_exists('apply_filters')) {
                    $mappings = apply_filters('veloom/custom_block_mappings', []);

                    if (is_array($mappings)) {
                        $registry->registerMany($mappings);
                    }
                }

                return $registry;
            }
        );
        $this->container->singleton(
            BlockTransformer::class,
            fn (Container $container): BlockTransformer => new BlockTransformer(
                $container->get(CustomBlockMappingRegistry::class)
            )
        );
        $this->container->singleton(FieldValueNormalizer::class, static fn (): FieldValueNormalizer => new FieldValueNormalizer());
        $this->container->singleton(
            AcfFieldProvider::class,
            fn (Container $container): AcfFieldProvider => new AcfFieldProvider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            MetaBoxProvider::class,
            fn (Container $container): MetaBoxProvider => new MetaBoxProvider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            Cmb2Provider::class,
            fn (Container $container): Cmb2Provider => new Cmb2Provider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            CarbonFieldsProvider::class,
            fn (Container $container): CarbonFieldsProvider => new CarbonFieldsProvider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            PodsFieldProvider::class,
            fn (Container $container): PodsFieldProvider => new PodsFieldProvider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            FieldmanagerFieldProvider::class,
            fn (Container $container): FieldmanagerFieldProvider => new FieldmanagerFieldProvider(
                $container->get(SettingsRepository::class),
                $container->get(FieldValueNormalizer::class)
            )
        );
        $this->container->singleton(
            FieldProviderRegistry::class,
            fn (Container $container): FieldProviderRegistry => new FieldProviderRegistry(
                [
                    $container->get(AcfFieldProvider::class),
                    $container->get(MetaBoxProvider::class),
                    $container->get(Cmb2Provider::class),
                    $container->get(CarbonFieldsProvider::class),
                    $container->get(PodsFieldProvider::class),
                    $container->get(FieldmanagerFieldProvider::class),
                ]
            )
        );
        $this->container->singleton(
            SeoProviderRegistry::class,
            static function (): SeoProviderRegistry {
                $registry = new SeoProviderRegistry(
                    [
                        new YoastSeoProvider(),
                        new RankMathSeoProvider(),
                        new AioSeoProvider(),
                        new SeoPressSeoProvider(),
                    ]
                );

                return $registry;
            }
        );
        $this->container->singleton(
            SEOTransformer::class,
            fn (Container $container): SEOTransformer => new SEOTransformer(
                $container->get(SettingsRepository::class),
                $container->get(SeoProviderRegistry::class)
            )
        );
        $this->container->singleton(
            MultilingualProviderRegistry::class,
            static function (): MultilingualProviderRegistry {
                return new MultilingualProviderRegistry(
                    [
                        new WpmlProvider(),
                        new PolylangProvider(),
                    ]
                );
            }
        );
        $this->container->singleton(UserTransformer::class, static fn (): UserTransformer => new UserTransformer());
        $this->container->singleton(TermTransformer::class, static fn (): TermTransformer => new TermTransformer());
        $this->container->singleton(MediaTransformer::class, static fn (): MediaTransformer => new MediaTransformer());
        $this->container->singleton(MenuTransformer::class, static fn (): MenuTransformer => new MenuTransformer());
        $this->container->singleton(
            PostTransformer::class,
            fn (Container $container): PostTransformer => new PostTransformer(
                $container->get(BlockTransformer::class),
                $container->get(SEOTransformer::class),
                $container->get(FieldProviderRegistry::class),
                $container->get(UserTransformer::class),
                $container->get(MultilingualProviderRegistry::class)
            )
        );
        $this->container->singleton(
            PageTransformer::class,
            fn (Container $container): PageTransformer => new PageTransformer(
                $container->get(BlockTransformer::class),
                $container->get(SEOTransformer::class),
                $container->get(FieldProviderRegistry::class),
                $container->get(UserTransformer::class),
                $container->get(MultilingualProviderRegistry::class)
            )
        );
        $this->container->singleton(
            SchemaBuilder::class,
            static fn (): SchemaBuilder => new SchemaBuilder()
        );
        $this->container->singleton(
            Generator::class,
            fn (Container $container): Generator => new Generator(
                $container->get(SettingsRepository::class),
                $container->get(SchemaBuilder::class)
            )
        );
        $this->container->singleton(
            TypeScriptSdkGenerator::class,
            static fn (): TypeScriptSdkGenerator => new TypeScriptSdkGenerator()
        );
        $this->container->singleton(ZodSchemaGenerator::class, static fn (): ZodSchemaGenerator => new ZodSchemaGenerator());
        $this->container->singleton(NpmSdkPublisher::class, static fn (): NpmSdkPublisher => new NpmSdkPublisher());
        $this->container->singleton(ReactHooksGenerator::class, static fn (): ReactHooksGenerator => new ReactHooksGenerator());
        $this->container->singleton(NextjsIntegrationGenerator::class, static fn (): NextjsIntegrationGenerator => new NextjsIntegrationGenerator());
        $this->container->singleton(NuxtModuleGenerator::class, static fn (): NuxtModuleGenerator => new NuxtModuleGenerator());
        $this->container->singleton(AstroIntegrationGenerator::class, static fn (): AstroIntegrationGenerator => new AstroIntegrationGenerator());
        $this->container->singleton(BlockPreviewRenderer::class, static fn (): BlockPreviewRenderer => new BlockPreviewRenderer());
        $this->container->singleton(RequestCoalescer::class, static fn (): RequestCoalescer => new RequestCoalescer());
        $this->container->singleton(EdgeWorkerDocGenerator::class, static fn (): EdgeWorkerDocGenerator => new EdgeWorkerDocGenerator());
        $this->container->singleton(
            MetricsCollector::class,
            fn (Container $container): MetricsCollector => new MetricsCollector(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            Tracer::class,
            fn (Container $container): Tracer => new Tracer(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            ObservabilityController::class,
            fn (Container $container): ObservabilityController => new ObservabilityController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(MetricsCollector::class),
                $container->get(Tracer::class),
                $container->get(EdgeWorkerDocGenerator::class),
            )
        );
        $this->container->singleton(
            SdkEcosystemController::class,
            fn (Container $container): SdkEcosystemController => new SdkEcosystemController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(Generator::class),
                $container->get(ZodSchemaGenerator::class),
                $container->get(NpmSdkPublisher::class),
                $container->get(ReactHooksGenerator::class),
                $container->get(NextjsIntegrationGenerator::class),
                $container->get(NuxtModuleGenerator::class),
                $container->get(AstroIntegrationGenerator::class),
                $container->get(BlockPreviewRenderer::class),
            )
        );
        $this->container->singleton(
            RateLimiter::class,
            static fn (): RateLimiter => new RateLimiter()
        );
        $this->container->singleton(
            CorsPolicy::class,
            fn (Container $container): CorsPolicy => new CorsPolicy(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            RestPerformanceManager::class,
            fn (Container $container): RestPerformanceManager => new RestPerformanceManager(
                $container->get(SettingsRepository::class),
                $container->get(RateLimiter::class),
                $container->get(CorsPolicy::class)
            )
        );
        $this->container->singleton(
            BearerTokenAuthenticator::class,
            fn (Container $container): BearerTokenAuthenticator => new BearerTokenAuthenticator(
                $container->get(TokenManager::class),
                $container->get(SettingsRepository::class),
                $container->get(RateLimiter::class),
                $container->get(RestPerformanceManager::class)
            )
        );
        $this->container->singleton(
            SettingsPage::class,
            fn (Container $container): SettingsPage => new SettingsPage(
                $container->get(SettingsRepository::class),
                $container->get(TokenManager::class),
                $container->get(PreviewManager::class),
                $container->get(WebhookDispatcher::class),
                $container->get(WebhookDeliveryLog::class),
                $container->get(CacheManager::class)
            )
        );
        $this->container->singleton(
            \Veloom\Settings\DashboardPage::class,
            fn (Container $container): \Veloom\Settings\DashboardPage => new \Veloom\Settings\DashboardPage(
                $container->get(AuditLog::class),
                $container->get(\Veloom\Observability\MetricsCollector::class),
                $container->get(CacheManager::class),
                $container->get(SettingsRepository::class),
            )
        );
        $this->container->singleton(
            BatchController::class,
            fn (Container $container): BatchController => new BatchController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class)
            )
        );
        $this->container->singleton(
            PostsController::class,
            fn (Container $container): PostsController => new PostsController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PostTransformer::class)
            )
        );
        $this->container->singleton(
            PagesController::class,
            fn (Container $container): PagesController => new PagesController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PageTransformer::class)
            )
        );
        $this->container->singleton(
            PreviewController::class,
            fn (Container $container): PreviewController => new PreviewController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PreviewManager::class),
                $container->get(PostTransformer::class),
                $container->get(PageTransformer::class)
            )
        );
        $this->container->singleton(
            PreviewTokensController::class,
            fn (Container $container): PreviewTokensController => new PreviewTokensController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PreviewManager::class)
            )
        );
        $this->container->singleton(
            MenusController::class,
            fn (Container $container): MenusController => new MenusController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(MenuTransformer::class)
            )
        );
        $this->container->singleton(
            RoutesController::class,
            fn (Container $container): RoutesController => new RoutesController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class)
            )
        );
        $this->container->singleton(
            SeoController::class,
            fn (Container $container): SeoController => new SeoController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(SEOTransformer::class)
            )
        );
        $this->container->singleton(
            SiteController::class,
            fn (Container $container): SiteController => new SiteController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class)
            )
        );
        $this->container->singleton(
            TaxonomiesController::class,
            fn (Container $container): TaxonomiesController => new TaxonomiesController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(TermTransformer::class)
            )
        );
        $this->container->singleton(
            MediaController::class,
            fn (Container $container): MediaController => new MediaController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(MediaTransformer::class)
            )
        );
        $this->container->singleton(ImageTransformer::class, static fn (): ImageTransformer => new ImageTransformer());
        $this->container->singleton(BlurhashGenerator::class, static fn (): BlurhashGenerator => new BlurhashGenerator());
        $this->container->singleton(SrcsetGenerator::class, static fn (): SrcsetGenerator => new SrcsetGenerator());
        $this->container->singleton(VideoMetadataExtractor::class, static fn (): VideoMetadataExtractor => new VideoMetadataExtractor());
        $this->container->singleton(SvgSanitizer::class, static fn (): SvgSanitizer => new SvgSanitizer());
        $this->container->singleton(
            CdnUrlRewriter::class,
            fn (Container $container): CdnUrlRewriter => new CdnUrlRewriter(
                $container->get(SettingsRepository::class)
            )
        );
        $this->container->singleton(
            MediaOptimizationController::class,
            fn (Container $container): MediaOptimizationController => new MediaOptimizationController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(ImageTransformer::class),
                $container->get(BlurhashGenerator::class),
                $container->get(SrcsetGenerator::class),
                $container->get(VideoMetadataExtractor::class),
                $container->get(SvgSanitizer::class),
                $container->get(CdnUrlRewriter::class),
            )
        );
        $this->container->singleton(
            UsersController::class,
            fn (Container $container): UsersController => new UsersController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(UserTransformer::class)
            )
        );
        $this->container->singleton(
            OpenApiController::class,
            fn (Container $container): OpenApiController => new OpenApiController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(Generator::class)
            )
        );
        $this->container->singleton(
            SettingsController::class,
            fn (Container $container): SettingsController => new SettingsController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class)
            )
        );
        $this->container->singleton(
            TypeScriptSdkController::class,
            fn (Container $container): TypeScriptSdkController => new TypeScriptSdkController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(Generator::class),
                $container->get(TypeScriptSdkGenerator::class)
            )
        );
        $this->container->singleton(
            WebhookController::class,
            fn (Container $container): WebhookController => new WebhookController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(WebhookDeliveryLog::class),
                $container->get(WebhookDispatcher::class)
            )
        );
        $this->container->singleton(
            LanguagesController::class,
            fn (Container $container): LanguagesController => new LanguagesController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(MultilingualProviderRegistry::class)
            )
        );
        $this->container->singleton(
            RevisionsController::class,
            fn (Container $container): RevisionsController => new RevisionsController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(PostTransformer::class)
            )
        );
        $this->container->singleton(
            Commands::class,
            fn (Container $container): Commands => new Commands(
                $container->get(CacheManager::class),
                $container->get(TokenManager::class),
                $container->get(Generator::class),
                $container->get(TypeScriptSdkGenerator::class),
                $container->get(WebhookDispatcher::class),
                $container->get(AuditLog::class),
                $container->get(MetricsCollector::class)
            )
        );
        $this->container->singleton(
            SitemapController::class,
            fn (Container $container): SitemapController => new SitemapController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(MultilingualProviderRegistry::class)
            )
        );
        $this->container->singleton(
            HealthController::class,
            fn (Container $container): HealthController => new HealthController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(TokenManager::class),
                $container->get(WebhookDeliveryLog::class),
                $container->get(Generator::class),
                $container->get(AuditLog::class),
                $container->get(MetricsCollector::class)
            )
        );
        $this->container->singleton(
            GraphQLManager::class,
            fn (Container $container): GraphQLManager => new GraphQLManager(
                $container->get(PostTransformer::class),
                $container->get(PageTransformer::class),
                $container->get(MenuTransformer::class),
                $container->get(TermTransformer::class),
                $container->get(MediaTransformer::class)
            )
        );
        $this->container->singleton(
            GraphQLController::class,
            fn (Container $container): GraphQLController => new GraphQLController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(GraphQLManager::class)
            )
        );
        $this->container->singleton(
            RealtimeController::class,
            fn (Container $container): RealtimeController => new RealtimeController(
                $container->get(SettingsRepository::class),
                $container->get(CacheManager::class),
                $container->get(RealtimeManager::class),
                $container->get(TokenManager::class),
                $container->get(ChannelRegistry::class),
            )
        );
        $this->container->singleton(
            Routes::class,
            fn (Container $container): Routes => new Routes(
                [
                    $container->get(BatchController::class),
                    $container->get(PostsController::class),
                    $container->get(PagesController::class),
                    $container->get(PreviewController::class),
                    $container->get(PreviewTokensController::class),
                    $container->get(MenusController::class),
                    $container->get(RoutesController::class),
                    $container->get(SeoController::class),
                    $container->get(SiteController::class),
                    $container->get(TaxonomiesController::class),
                    $container->get(MediaController::class),
                    $container->get(MediaOptimizationController::class),
                    $container->get(UsersController::class),
                    $container->get(OpenApiController::class),
                    $container->get(SettingsController::class),
                    $container->get(TypeScriptSdkController::class),
                    $container->get(SdkEcosystemController::class),
                    $container->get(ObservabilityController::class),
                    $container->get(WebhookController::class),
                    $container->get(LanguagesController::class),
                    $container->get(RevisionsController::class),
                    $container->get(SitemapController::class),
                    $container->get(HealthController::class),
                    $container->get(GraphQLController::class),
                    $container->get(RealtimeController::class),
                ],
                $container->get(BearerTokenAuthenticator::class)
            )
        );
    }

    public function handleStatusTransition(string $newStatus, string $oldStatus, WP_Post $post): void
    {
        if ($this->isSkippablePost((int) $post->ID)) {
            return;
        }

        if ($newStatus === 'publish' && $oldStatus !== 'publish' && $this->shouldDispatchForPost($post)) {
            $this->dispatchWebhook(
                'content_published',
                [
                    'resource' => $this->postResource($post),
                    'meta' => ['oldStatus' => $oldStatus, 'newStatus' => $newStatus],
                ]
            );
        }
    }

    public function handleContentUpdate(int $postId, WP_Post $post, bool $update): void
    {
        if (! $update || $this->isSkippablePost($postId) || ! $this->shouldDispatchForPost($post)) {
            return;
        }

        $this->dispatchWebhook(
            'content_updated',
            [
                'resource' => $this->postResource($post),
                'meta' => ['postId' => $postId],
            ]
        );
    }

    public function handleContentDeletion(int $postId, WP_Post $post): void
    {
        if ($this->isSkippablePost($postId) || ! $this->shouldDispatchForPost($post)) {
            return;
        }

        $this->dispatchWebhook(
            'content_deleted',
            [
                'resource' => $this->postResource($post),
                'meta' => ['postId' => $postId],
            ]
        );
    }

    public function handleMenuUpdate(int $menuId): void
    {
        $this->dispatchWebhook(
            'menu_updated',
            [
                'resource' => [
                    'type' => 'menu',
                    'id' => $menuId,
                ],
                'meta' => ['action' => 'updated'],
            ]
        );
    }

    public function handleMenuDelete(int $menuId): void
    {
        $this->dispatchWebhook(
            'menu_updated',
            [
                'resource' => [
                    'type' => 'menu',
                    'id' => $menuId,
                ],
                'meta' => ['action' => 'deleted'],
            ]
        );
    }

    /**
     * @param array<string, mixed> $oldValue
     * @param array<string, mixed> $value
     */
    public function handleSettingsUpdate(array $oldValue, array $value): void
    {
        $this->dispatchWebhook(
            'settings_updated',
            [
                'resource' => [
                    'type' => 'settings',
                    'id' => SettingsRepository::OPTION_NAME,
                ],
                'meta' => [
                    'changedKeys' => array_values(array_keys(array_diff_assoc($value, $oldValue))),
                ],
            ]
        );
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

        $this->dispatchWebhook(
            'seo_updated',
            [
                'resource' => $this->postResource($post),
                'meta' => ['metaKey' => $metaKey, 'action' => 'updated'],
            ]
        );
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

        $this->dispatchWebhook(
            'seo_updated',
            [
                'resource' => $this->postResource($post),
                'meta' => ['metaKey' => $metaKey, 'action' => 'deleted'],
            ]
        );
    }

    private function resolveSseBackend(Container $container): SseBackendInterface
    {
        $backend = (string) $container->get(SettingsRepository::class)->get('realtime_backend', 'transient');

        if ($backend === 'redis') {
            $redis = new RedisPubSubBackend($container->get(SettingsRepository::class));

            if ($redis->isAvailable()) {
                return $redis;
            }
        }

        return new TransientSseBackend();
    }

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

    /**
     * @return array<string, mixed>
     */
    private function postResource(WP_Post $post): array
    {
        return [
            'type' => (string) $post->post_type,
            'id' => (int) $post->ID,
            'slug' => (string) $post->post_name,
            'status' => (string) $post->post_status,
            'url' => function_exists('get_permalink') ? (string) get_permalink($post) : '',
        ];
    }

    private function isSeoMetaKey(string $metaKey): bool
    {
        $prefixes = apply_filters(
            'veloom/seo_meta_prefixes',
            ['_yoast_wpseo_', 'rank_math_', '_rank_math_', '_aioseo_', '_seopress_']
        );

        if (! is_array($prefixes)) {
            return false;
        }

        foreach ($prefixes as $prefix) {
            $prefix = (string) $prefix;

            if ($prefix === '') {
                continue;
            }

            if (str_starts_with($metaKey, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
