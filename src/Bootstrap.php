<?php

declare(strict_types=1);

namespace TypeBlock;

use TypeBlock\API\Controllers\GraphQLController;
use TypeBlock\API\Controllers\HealthController;
use TypeBlock\API\Controllers\LanguagesController;
use TypeBlock\API\Controllers\MediaController;
use TypeBlock\API\Controllers\MediaOptimizationController;
use TypeBlock\API\Controllers\MenusController;
use TypeBlock\API\Controllers\ObservabilityController;
use TypeBlock\API\Controllers\OpenApiController;
use TypeBlock\API\Controllers\PagesController;
use TypeBlock\API\Controllers\PreviewController;
use TypeBlock\API\Controllers\PreviewTokensController;
use TypeBlock\API\Controllers\PostsController;
use TypeBlock\API\Controllers\RevisionsController;
use TypeBlock\API\Controllers\RoutesController;
use TypeBlock\API\Controllers\SeoController;
use TypeBlock\API\Controllers\SiteController;
use TypeBlock\API\Controllers\SitemapController;
use TypeBlock\API\Controllers\TaxonomiesController;
use TypeBlock\API\Controllers\SdkEcosystemController;
use TypeBlock\API\Controllers\TypeScriptSdkController;
use TypeBlock\API\Controllers\UsersController;
use TypeBlock\API\Controllers\RealtimeController;
use TypeBlock\API\Controllers\SettingsController;
use TypeBlock\API\Controllers\WebhookController;
use TypeBlock\CLI\Commands;
use TypeBlock\Realtime\ChannelRegistry;
use TypeBlock\Realtime\RedisPubSubBackend;
use TypeBlock\Realtime\RealtimeEventDispatcher;
use TypeBlock\Realtime\RealtimeManager;
use TypeBlock\Realtime\SseBackendInterface;
use TypeBlock\Realtime\SseEmitter;
use TypeBlock\Realtime\TransientSseBackend;
use TypeBlock\GraphQL\GraphQLManager;
use TypeBlock\Multilingual\MultilingualProviderRegistry;
use TypeBlock\Multilingual\Providers\PolylangProvider;
use TypeBlock\Multilingual\Providers\WpmlProvider;
use TypeBlock\API\Middleware\BearerTokenAuthenticator;
use TypeBlock\API\Middleware\CorsPolicy;
use TypeBlock\API\Middleware\RateLimiter;
use TypeBlock\API\Middleware\RestPerformanceManager;
use TypeBlock\API\Routes;
use TypeBlock\Auth\AuditLog;
use TypeBlock\Auth\IpAccessControl;
use TypeBlock\Auth\JwtAuthenticator;
use TypeBlock\Auth\MultiTenantManager;
use TypeBlock\Auth\RoutePermissionPolicy;
use TypeBlock\Auth\TokenManager;
use TypeBlock\Auth\TokenScope;
use TypeBlock\Auth\TokenScopeValidator;
use TypeBlock\Cache\CacheManager;
use TypeBlock\Fields\AcfFieldProvider;
use TypeBlock\Fields\CarbonFieldsProvider;
use TypeBlock\Fields\Cmb2Provider;
use TypeBlock\Fields\FieldmanagerFieldProvider;
use TypeBlock\Fields\FieldProviderRegistry;
use TypeBlock\Fields\FieldValueNormalizer;
use TypeBlock\Fields\MetaBoxProvider;
use TypeBlock\Fields\PodsFieldProvider;
use TypeBlock\Observability\EdgeWorkerDocGenerator;
use TypeBlock\Observability\MetricsCollector;
use TypeBlock\Observability\RequestCoalescer;
use TypeBlock\Observability\Tracer;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\OpenAPI\SchemaBuilder;
use TypeBlock\Preview\PreviewManager;
use TypeBlock\Preview\PreviewTokenCodec;
use TypeBlock\SDK\AstroIntegrationGenerator;
use TypeBlock\SDK\BlockPreviewRenderer;
use TypeBlock\SDK\NextjsIntegrationGenerator;
use TypeBlock\SDK\NpmSdkPublisher;
use TypeBlock\SDK\NuxtModuleGenerator;
use TypeBlock\SDK\ReactHooksGenerator;
use TypeBlock\SDK\TypeScriptSdkGenerator;
use TypeBlock\SDK\ZodSchemaGenerator;
use TypeBlock\SEO\Providers\AioSeoProvider;
use TypeBlock\SEO\Providers\RankMathSeoProvider;
use TypeBlock\SEO\Providers\SeoPressSeoProvider;
use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\SEO\SeoProviderRegistry;
use TypeBlock\Settings\SettingsPage;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Support\Container;
use TypeBlock\Transformers\BlockTransformer;
use TypeBlock\Transformers\CustomBlockMappingRegistry;
use TypeBlock\Media\BlurhashGenerator;
use TypeBlock\Media\CdnUrlRewriter;
use TypeBlock\Media\ImageTransformer;
use TypeBlock\Media\SrcsetGenerator;
use TypeBlock\Media\SvgSanitizer;
use TypeBlock\Media\VideoMetadataExtractor;
use TypeBlock\Transformers\MediaTransformer;
use TypeBlock\Transformers\MenuTransformer;
use TypeBlock\Transformers\PageTransformer;
use TypeBlock\Transformers\PostTransformer;
use TypeBlock\Transformers\SEOTransformer;
use TypeBlock\Transformers\TermTransformer;
use TypeBlock\Transformers\UserTransformer;
use TypeBlock\Webhooks\WebhookDeliveryLog;
use TypeBlock\Webhooks\WebhookDispatcher;
use TypeBlock\Webhooks\WebhookDispatcherV2;
use TypeBlock\Webhooks\WebhookEndpointHealthMonitor;
use TypeBlock\Webhooks\WebhookPayloadFactory;
use TypeBlock\Webhooks\ConditionalDeliveryEvaluator;
use TypeBlock\Webhooks\EventDeduplicator;
use TypeBlock\Webhooks\Subscriptions\SubscriptionFilter;
use TypeBlock\Webhooks\Subscriptions\WebhookSubscriptionRegistry;
use WP_Post;

final class Bootstrap
{
    private Container $container;

    public function __construct(private readonly string $pluginFile)
    {
        $this->container = new Container();
    }

    public function boot(): void
    {
        $this->registerServices();
        $this->loadTextDomain();
        $this->registerAsyncWebhookHooks();

        /** @var SettingsPage $settingsPage */
        $settingsPage = $this->container->get(SettingsPage::class);
        $settingsPage->setDashboardPage($this->container->get(\TypeBlock\Settings\DashboardPage::class));

        /** @var Routes $routes */
        $routes = $this->container->get(Routes::class);

        /** @var RestPerformanceManager $restPerformance */
        $restPerformance = $this->container->get(RestPerformanceManager::class);

        add_action('admin_menu', [$settingsPage, 'registerMenu']);
        add_action('admin_init', [$settingsPage, 'registerSettings']);
        add_action('admin_post_typeblock_create_token', [$settingsPage, 'handleCreateToken']);
        add_action('admin_post_typeblock_regenerate_preview_secret', [$settingsPage, 'handleRegeneratePreviewSecret']);
        add_action('admin_post_typeblock_revoke_token', [$settingsPage, 'handleRevokeToken']);
        add_action('admin_post_typeblock_send_test_webhook', [$settingsPage, 'handleSendTestWebhook']);
        add_action('admin_post_typeblock_clear_webhook_log', [$settingsPage, 'handleClearWebhookLog']);
        add_action('admin_post_typeblock_flush_cache', [$this, 'handleFlushCache']);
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
        add_action('clean_post_cache', [$this, 'flushContentCache']);
        add_action('updated_post_meta', [$this, 'handleSeoMetaUpdate'], 10, 4);
        add_action('added_post_meta', [$this, 'handleSeoMetaUpdate'], 10, 4);
        add_action('deleted_post_meta', [$this, 'handleSeoMetaDelete'], 10, 4);
        add_action('created_term', [$this, 'flushTermCaches']);
        add_action('edited_terms', [$this, 'flushTermCaches']);
        add_action('delete_term', [$this, 'flushTermCaches']);
        add_action('wp_update_nav_menu', [$this, 'handleMenuUpdate']);
        add_action('wp_delete_nav_menu', [$this, 'handleMenuDelete']);
        add_action('wp_update_nav_menu', [$this, 'flushMenuCache']);
        add_action('wp_delete_nav_menu', [$this, 'flushMenuCache']);
        add_action('switch_theme', [$this, 'flushAllCache']);
        add_action('update_option_typeblock_settings', [$this, 'handleSettingsUpdate'], 10, 2);
        add_action('update_option_typeblock_settings', [$this, 'flushAllCache']);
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

            add_action('save_post',              [$dispatcher, 'onSavePost'],        20, 3);
            add_action('before_delete_post',     [$dispatcher, 'onDeletePost'],      20, 2);
            add_action('transition_post_status', [$dispatcher, 'onTransitionStatus'], 20, 3);
        }

        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            \WP_CLI::add_command('typeblock', $this->container->get(Commands::class));
        }
    }

    public function loadTextDomain(): void
    {
        load_plugin_textdomain(
            'typeblock',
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
        } elseif (is_string($postIdOrPost) && is_numeric($postIdOrPost)) {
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

    public function flushTermCaches(): void
    {
        $cache = $this->container->get(CacheManager::class);
        $cache->invalidateTags([
            'posts:collection',
            'pages:collection',
            'routes:collection',
            'seo:collection',
            'openapi:collection',
            'taxonomies:collection',
            'site:collection',
        ]);
    }

    public function flushMediaCache(): void
    {
        $this->container->get(CacheManager::class)->invalidateTags(['media:collection', 'posts:collection', 'pages:collection', 'openapi:collection']);
    }

    public function handleFlushCache(): void
    {
        if (! function_exists('current_user_can') || ! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage TypeBlock.', 'typeblock'));
        }

        check_admin_referer('typeblock_flush_cache');
        $this->container->get(CacheManager::class)->flushAll();

        wp_safe_redirect(admin_url('options-general.php?page=typeblock&tab=cache&flushed=1'));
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
        $this->container->singleton(
            JwtAuthenticator::class,
            fn (Container $container): JwtAuthenticator => new JwtAuthenticator(
                $container->get(SettingsRepository::class)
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
        );        $this->container->singleton(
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
                    $mappings = apply_filters('typeblock/custom_block_mappings', []);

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
                $container->get(WebhookDeliveryLog::class)
            )
        );
        $this->container->singleton(
            \TypeBlock\Settings\DashboardPage::class,
            fn (Container $container): \TypeBlock\Settings\DashboardPage => new \TypeBlock\Settings\DashboardPage(
                $container->get(AuditLog::class),
                $container->get(\TypeBlock\Observability\MetricsCollector::class),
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

    /**
     * @param array<string, mixed> $context
     */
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
            'typeblock/seo_meta_prefixes',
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
