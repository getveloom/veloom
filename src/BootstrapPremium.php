<?php

declare(strict_types=1);

namespace TypeBlock;

use TypeBlock\AI\ContentEmbeddingManager;
use TypeBlock\AI\Providers\WordPressSearchProvider;
use TypeBlock\API\Controllers\AiContentController;
use TypeBlock\API\Controllers\DeploymentController;
use TypeBlock\API\Controllers\CollaborativeCommentController;
use TypeBlock\API\Controllers\ContentApprovalController;
use TypeBlock\API\Controllers\ContentModelingController;
use TypeBlock\API\Controllers\EditorialStateController;
use TypeBlock\API\Controllers\ScheduledContentController;
use TypeBlock\API\Controllers\ExtensionRegistryController;
use TypeBlock\API\Controllers\DeveloperPortalController;
use TypeBlock\API\Controllers\SyndicationController;
use TypeBlock\Extensions\CapabilityAdvertisement;
use TypeBlock\Extensions\ExtensionRegistry;
use TypeBlock\Extensions\TypeBlockCompatibilityStandard;
use TypeBlock\Developer\SdkCompatibilityChecker;
use TypeBlock\Developer\WebhookSimulator;
use TypeBlock\Deployment\DeploymentConditionEvaluator;
use TypeBlock\Deployment\DeploymentManager;
use TypeBlock\Syndication\ContentMirrorScheduler;
use TypeBlock\Syndication\FederationManager;
use TypeBlock\Syndication\SyndicationLog;
use TypeBlock\Syndication\SyndicationPusher;
use TypeBlock\Deployment\Providers\CloudflarePagesDeploymentProvider;
use TypeBlock\Deployment\Providers\GenericWebhookDeploymentProvider;
use TypeBlock\Deployment\Providers\NetlifyDeploymentProvider;
use TypeBlock\Deployment\Providers\VercelDeploymentProvider;
use TypeBlock\Editorial\ContentApprovalWorkflow;
use TypeBlock\Editorial\ScheduledContentManager;
use TypeBlock\API\Controllers\GraphQLController;
use TypeBlock\API\Controllers\MediaOptimizationController;
use TypeBlock\API\Controllers\ObservabilityController;
use TypeBlock\API\Controllers\RealtimeController;
use TypeBlock\API\Controllers\SdkEcosystemController;
use TypeBlock\API\Controllers\SemanticSearchController;
use TypeBlock\Auth\AuditLog;
use TypeBlock\Auth\IpAccessControl;
use TypeBlock\Auth\JwtAuthenticator;
use TypeBlock\Auth\MultiTenantManager;
use TypeBlock\Auth\TokenScopeValidator;
use TypeBlock\Cache\Adapters\MemcachedCacheAdapter;
use TypeBlock\Cache\Adapters\RedisCacheAdapter;
use TypeBlock\Cache\CacheManager;
use TypeBlock\CDN\CdnPurgeManager;
use TypeBlock\CLI\Commands;
use TypeBlock\Content\BlockPatternLibrary;
use TypeBlock\Content\ContentDiffEngine;
use TypeBlock\Content\ContentRelationshipGraph;
use TypeBlock\Content\PostTypeRegistrar;
use TypeBlock\Content\SchemaDriftDetector;
use TypeBlock\Fields\AcfFieldProvider;
use TypeBlock\Fields\CarbonFieldsProvider;
use TypeBlock\Fields\Cmb2Provider;
use TypeBlock\Fields\FieldmanagerFieldProvider;
use TypeBlock\Fields\FieldProviderRegistry;
use TypeBlock\Fields\FieldValueNormalizer;
use TypeBlock\Fields\MetaBoxProvider;
use TypeBlock\Fields\PodsFieldProvider;
use TypeBlock\GraphQL\GraphQLManager;
use TypeBlock\License\LicenseManager;
use TypeBlock\Media\BlurhashGenerator;
use TypeBlock\Media\CdnUrlRewriter;
use TypeBlock\Media\ImageTransformer;
use TypeBlock\Media\SrcsetGenerator;
use TypeBlock\Media\SvgSanitizer;
use TypeBlock\Media\VideoMetadataExtractor;
use TypeBlock\Multilingual\MultilingualProviderRegistry;
use TypeBlock\Multilingual\Providers\PolylangProvider;
use TypeBlock\Multilingual\Providers\WpmlProvider;
use TypeBlock\Observability\EdgeWorkerDocGenerator;
use TypeBlock\Observability\MetricsCollector;
use TypeBlock\Observability\RequestCoalescer;
use TypeBlock\Observability\Tracer;
use TypeBlock\Realtime\RedisPubSubBackend;
use TypeBlock\Realtime\SseBackendInterface;
use TypeBlock\Realtime\TransientSseBackend;
use TypeBlock\SDK\AstroIntegrationGenerator;
use TypeBlock\SDK\BlockPreviewRenderer;
use TypeBlock\SDK\NextjsIntegrationGenerator;
use TypeBlock\SDK\NpmSdkPublisher;
use TypeBlock\SDK\NuxtModuleGenerator;
use TypeBlock\SDK\ReactHooksGenerator;
use TypeBlock\SDK\ZodSchemaGenerator;
use TypeBlock\SEO\Providers\AioSeoProvider;
use TypeBlock\SEO\Providers\RankMathSeoProvider;
use TypeBlock\SEO\Providers\SeoPressSeoProvider;
use TypeBlock\SEO\Providers\YoastSeoProvider;
use TypeBlock\SEO\SeoProviderRegistry;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Support\Container;
use TypeBlock\Transformers\MediaTransformer;
use TypeBlock\Transformers\MenuTransformer;
use TypeBlock\Transformers\PageTransformer;
use TypeBlock\Transformers\PostTransformer;
use TypeBlock\Transformers\SEOTransformer;
use TypeBlock\Transformers\TermTransformer;
use TypeBlock\Transformers\UserTransformer;

/**
 * Premium edition bootstrap.
 *
 * Extends BootstrapFree and overlays all premium services:
 *
 *  - All custom field providers (Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager)
 *  - All SEO providers (Rank Math, All-in-One SEO, SEOPress + Yoast)
 *  - Multilingual providers (WPML, Polylang)
 *  - Redis / Memcached cache adapters + request coalescing
 *  - CDN integration (Cloudflare, Fastly, Bunny, Vercel) + CDN URL rewriting
 *  - Full media optimization API (transform, srcset, blurhash, video, SVG)
 *  - JWT auth + scoped tokens + IP access control + audit log + multisite isolation
 *  - Redis Pub/Sub realtime backend
 *  - Webhook Platform v2 (subscriptions, conditions, circuit-breaking)
 *  - Full SDK ecosystem (Zod, React, Next.js, Nuxt, Astro, NPM publisher)
 *  - Observability (Prometheus, OTel, edge patterns)
 *  - Content modeling (patterns, graph, diff, schema drift, API CPT registration)
 *  - GraphQL layer
 *  - License Manager
 */
final class BootstrapPremium extends BootstrapFree
{
    protected function registerServices(): void
    {
        // Register all Free services first.
        parent::registerServices();

        $c = $this->container;

        // ---------------------------------------------------------------
        // License Manager
        // ---------------------------------------------------------------
        $c->singleton(LicenseManager::class, static fn () => new LicenseManager());

        // Register daily license re-validation cron.
        add_action(LicenseManager::CRON_HOOK, fn () => $c->get(LicenseManager::class)->revalidate());
        // P1 #21: separate hook for background single-event revalidation (avoids duplicate daily event).
        add_action('typeblock_license_recheck_now', fn () => $c->get(LicenseManager::class)->revalidate());

        // P1 #22: async unhealthy-endpoint email notification.
        add_action('typeblock_send_unhealthy_endpoint_email', static function (string $adminEmail, string $url): void {
            $siteName = function_exists('get_bloginfo') ? get_bloginfo('name') : 'TypeBlock';
            $subject  = "[{$siteName}] Webhook endpoint marked unhealthy";
            $message  = "The following webhook endpoint has been automatically suspended after repeated failures:\n\n"
                      . $url . "\n\n"
                      . "Deliveries will resume automatically after the back-off window expires.\n"
                      . "Reset its health status from the TypeBlock Webhook dashboard.";
            wp_mail($adminEmail, $subject, $message);
        }, 10, 2);

        // Wire the License tab into the shared SettingsPage.
        add_action('admin_init', function () use ($c): void {
            $licenseTab = new \TypeBlock\Settings\LicenseSettingsPage($c->get(LicenseManager::class));
            $licenseTab->registerActions();
            $c->get(\TypeBlock\Settings\SettingsPage::class)->setLicenseTab($licenseTab);
        });

        // ---------------------------------------------------------------
        // Upgraded cache: Redis / Memcached adapters + coalescing
        // ---------------------------------------------------------------
        $c->singleton(RequestCoalescer::class, static fn () => new RequestCoalescer());

        // Override CacheManager to include CDN purge manager.
        $c->singleton(CacheManager::class, fn ($c) => new CacheManager(
            null,
            $c->get(SettingsRepository::class),
            new CdnPurgeManager(null, $c->get(SettingsRepository::class)),
        ));

        // ---------------------------------------------------------------
        // CDN URL rewriter for media
        // ---------------------------------------------------------------
        $c->singleton(CdnUrlRewriter::class, fn ($c) => new CdnUrlRewriter($c->get(SettingsRepository::class)));

        // ---------------------------------------------------------------
        // Auth — Premium additions
        // ---------------------------------------------------------------
        $c->singleton(JwtAuthenticator::class,   fn ($c) => new JwtAuthenticator($c->get(SettingsRepository::class)));
        $c->singleton(TokenScopeValidator::class, fn ($c) => new TokenScopeValidator($c->get(SettingsRepository::class)));
        $c->singleton(IpAccessControl::class,     fn ($c) => new IpAccessControl($c->get(SettingsRepository::class)));
        $c->singleton(AuditLog::class,            fn ($c) => new AuditLog($c->get(SettingsRepository::class)));
        $c->singleton(MultiTenantManager::class,  fn ($c) => new MultiTenantManager($c->get(SettingsRepository::class)));

        // Override BearerTokenAuthenticator to include JWT, IP ACL and scope validation.
        $c->singleton(\TypeBlock\API\Middleware\BearerTokenAuthenticator::class, fn ($c) => new \TypeBlock\API\Middleware\BearerTokenAuthenticator(
            $c->get(\TypeBlock\Auth\TokenManager::class),
            $c->get(SettingsRepository::class),
            $c->get(\TypeBlock\API\Middleware\RateLimiter::class),
            $c->get(\TypeBlock\API\Middleware\RestPerformanceManager::class),
            $c->get(JwtAuthenticator::class),
            $c->get(IpAccessControl::class),
            $c->get(TokenScopeValidator::class),
        ));

        // ---------------------------------------------------------------
        // Field providers — all six (override free's ACF-only registry)
        // ---------------------------------------------------------------
        $c->singleton(FieldValueNormalizer::class, static fn () => new FieldValueNormalizer());
        $c->singleton(AcfFieldProvider::class,         fn ($c) => new AcfFieldProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(MetaBoxProvider::class,          fn ($c) => new MetaBoxProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(Cmb2Provider::class,             fn ($c) => new Cmb2Provider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(CarbonFieldsProvider::class,     fn ($c) => new CarbonFieldsProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(PodsFieldProvider::class,        fn ($c) => new PodsFieldProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(FieldmanagerFieldProvider::class, fn ($c) => new FieldmanagerFieldProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(FieldProviderRegistry::class, fn ($c) => new FieldProviderRegistry([
            $c->get(AcfFieldProvider::class),
            $c->get(MetaBoxProvider::class),
            $c->get(Cmb2Provider::class),
            $c->get(CarbonFieldsProvider::class),
            $c->get(PodsFieldProvider::class),
            $c->get(FieldmanagerFieldProvider::class),
        ]));

        // ---------------------------------------------------------------
        // SEO providers — all four
        // ---------------------------------------------------------------
        $c->singleton(SeoProviderRegistry::class, static fn () => new SeoProviderRegistry([
            new YoastSeoProvider(), new RankMathSeoProvider(), new AioSeoProvider(), new SeoPressSeoProvider(),
        ]));
        $c->singleton(SEOTransformer::class, fn ($c) => new SEOTransformer($c->get(SettingsRepository::class), $c->get(SeoProviderRegistry::class)));

        // ---------------------------------------------------------------
        // Multilingual — WPML + Polylang
        // ---------------------------------------------------------------
        $c->singleton(MultilingualProviderRegistry::class, static fn () => new MultilingualProviderRegistry([
            new WpmlProvider(), new PolylangProvider(),
        ]));

        // Rebuild transformers that depend on the upgraded registries.
        $c->singleton(PostTransformer::class, fn ($c) => new PostTransformer(
            $c->get(\TypeBlock\Transformers\BlockTransformer::class), $c->get(SEOTransformer::class),
            $c->get(FieldProviderRegistry::class), $c->get(UserTransformer::class),
            $c->get(MultilingualProviderRegistry::class),
        ));
        $c->singleton(PageTransformer::class, fn ($c) => new PageTransformer(
            $c->get(\TypeBlock\Transformers\BlockTransformer::class), $c->get(SEOTransformer::class),
            $c->get(FieldProviderRegistry::class), $c->get(UserTransformer::class),
            $c->get(MultilingualProviderRegistry::class),
        ));

        // ---------------------------------------------------------------
        // Realtime — upgrade to Redis Pub/Sub backend when available
        // ---------------------------------------------------------------
        $c->singleton(SseBackendInterface::class, fn ($c) => $this->resolveSseBackend($c));

        // ---------------------------------------------------------------
        // Media optimization API
        // ---------------------------------------------------------------
        $c->singleton(ImageTransformer::class,        static fn () => new ImageTransformer());
        $c->singleton(BlurhashGenerator::class,       static fn () => new BlurhashGenerator());
        $c->singleton(SrcsetGenerator::class,         static fn () => new SrcsetGenerator());
        $c->singleton(VideoMetadataExtractor::class,  static fn () => new VideoMetadataExtractor());
        $c->singleton(SvgSanitizer::class,            static fn () => new SvgSanitizer());
        $c->singleton(MediaOptimizationController::class, fn ($c) => new MediaOptimizationController(
            $c->get(SettingsRepository::class), $c->get(CacheManager::class),
            $c->get(ImageTransformer::class),   $c->get(BlurhashGenerator::class),
            $c->get(SrcsetGenerator::class),    $c->get(VideoMetadataExtractor::class),
            $c->get(SvgSanitizer::class),       $c->get(CdnUrlRewriter::class),
        ));

        // ---------------------------------------------------------------
        // SDK ecosystem
        // ---------------------------------------------------------------
        $c->singleton(ZodSchemaGenerator::class,           static fn () => new ZodSchemaGenerator());
        $c->singleton(NpmSdkPublisher::class,              static fn () => new NpmSdkPublisher());
        $c->singleton(ReactHooksGenerator::class,          static fn () => new ReactHooksGenerator());
        $c->singleton(NextjsIntegrationGenerator::class,   static fn () => new NextjsIntegrationGenerator());
        $c->singleton(NuxtModuleGenerator::class,          static fn () => new NuxtModuleGenerator());
        $c->singleton(AstroIntegrationGenerator::class,    static fn () => new AstroIntegrationGenerator());
        $c->singleton(BlockPreviewRenderer::class,         static fn () => new BlockPreviewRenderer());
        $c->singleton(SdkEcosystemController::class, fn ($c) => new SdkEcosystemController(
            $c->get(SettingsRepository::class),     $c->get(CacheManager::class),
            $c->get(\TypeBlock\OpenAPI\Generator::class), $c->get(ZodSchemaGenerator::class),
            $c->get(NpmSdkPublisher::class),        $c->get(ReactHooksGenerator::class),
            $c->get(NextjsIntegrationGenerator::class), $c->get(NuxtModuleGenerator::class),
            $c->get(AstroIntegrationGenerator::class),  $c->get(BlockPreviewRenderer::class),
        ));

        // ---------------------------------------------------------------
        // Observability
        // ---------------------------------------------------------------
        $c->singleton(MetricsCollector::class,    fn ($c) => new MetricsCollector($c->get(SettingsRepository::class)));
        $c->singleton(Tracer::class,              fn ($c) => new Tracer($c->get(SettingsRepository::class)));
        $c->singleton(EdgeWorkerDocGenerator::class, static fn () => new EdgeWorkerDocGenerator());
        $c->singleton(ObservabilityController::class, fn ($c) => new ObservabilityController(
            $c->get(SettingsRepository::class), $c->get(CacheManager::class),
            $c->get(MetricsCollector::class),   $c->get(Tracer::class),
            $c->get(EdgeWorkerDocGenerator::class),
        ));

        // ---------------------------------------------------------------
        // Content modeling
        // ---------------------------------------------------------------
        $c->singleton(BlockPatternLibrary::class,      static fn () => new BlockPatternLibrary());
        $c->singleton(ContentRelationshipGraph::class, static fn () => new ContentRelationshipGraph());
        $c->singleton(ContentDiffEngine::class,        static fn () => new ContentDiffEngine());
        $c->singleton(SchemaDriftDetector::class,      fn ($c) => new SchemaDriftDetector($c->get(SettingsRepository::class)));
        $c->singleton(PostTypeRegistrar::class,        fn ($c) => new PostTypeRegistrar($c->get(SettingsRepository::class)));
        $c->singleton(ContentModelingController::class, fn ($c) => new ContentModelingController(
            $c->get(SettingsRepository::class),    $c->get(CacheManager::class),
            $c->get(BlockPatternLibrary::class),   $c->get(ContentRelationshipGraph::class),
            $c->get(ContentDiffEngine::class),     $c->get(SchemaDriftDetector::class),
            $c->get(PostTypeRegistrar::class),     $c->get(\TypeBlock\OpenAPI\Generator::class),
        ));

        // ---------------------------------------------------------------
        // AI-Native Content API (Phase 20)
        // ---------------------------------------------------------------
        $c->singleton(WordPressSearchProvider::class, fn ($c) => new WordPressSearchProvider(
            $c->get(SettingsRepository::class),
        ));

        // Allow the active provider to be swapped via filter:
        // add_filter('typeblock/semantic_search_provider', fn () => new MyVectorProvider());
        $c->singleton(\TypeBlock\AI\Providers\SemanticSearchProviderInterface::class, function ($c) {
            $provider = apply_filters(
                'typeblock/semantic_search_provider',
                $c->get(WordPressSearchProvider::class)
            );
            return $provider instanceof \TypeBlock\AI\Providers\SemanticSearchProviderInterface
                ? $provider
                : $c->get(WordPressSearchProvider::class);
        });

        $c->singleton(ContentEmbeddingManager::class, fn ($c) => new ContentEmbeddingManager(
            $c->get(SettingsRepository::class),
            $c->get(\TypeBlock\AI\Providers\SemanticSearchProviderInterface::class),
            $c->get(FieldProviderRegistry::class),
        ));

        $c->singleton(SemanticSearchController::class, fn ($c) => new SemanticSearchController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\TypeBlock\AI\Providers\SemanticSearchProviderInterface::class),
        ));

        $c->singleton(AiContentController::class, fn ($c) => new AiContentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ContentEmbeddingManager::class),
            $c->get(\TypeBlock\AI\Providers\SemanticSearchProviderInterface::class),
        ));

        // Register the async embedding cron handler.
        // Cast to int explicitly — WP cron deserialises args as strings.
        add_action(ContentEmbeddingManager::HOOK_EMBED_POST, fn ($postId) => $c->get(ContentEmbeddingManager::class)->embedPost((int) $postId));

        // Schedule incremental re-embedding on post save.
        add_action('save_post', function (int $postId) use ($c): void {
            try {
                $c->get(ContentEmbeddingManager::class)->scheduleEmbedding($postId);
            } catch (\Throwable $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('[TypeBlock] Embedding schedule failed on save_post: ' . $e->getMessage());
                }
            }
        });

        // Clean up embedding on deletion.
        add_action('before_delete_post', function (int $postId) use ($c): void {
            $c->get(ContentEmbeddingManager::class)->deleteEmbedding($postId);
        });

        // P1 #17: Consolidated single save_post hook for all Premium cache tag invalidations.
        // Replaces 4 separate closures (ai, editorial, developer, syndication) with one batched call.
        add_action('save_post', fn () => $c->get(CacheManager::class)->invalidateTags([
            'ai:collection',
            'editorial:collection',
            'developer:collection',
            'syndication:collection',
        ]), 20);
        add_action('before_delete_post', fn () => $c->get(CacheManager::class)->invalidateTags([
            'ai:collection',
            'editorial:collection',
            'syndication:collection',
            'developer:collection',
        ]), 20);

        // ---------------------------------------------------------------
        // Universal Deployment Adapters (Phase 22)
        // ---------------------------------------------------------------
        $c->singleton(VercelDeploymentProvider::class,          fn ($c) => new VercelDeploymentProvider($c->get(SettingsRepository::class)));
        $c->singleton(NetlifyDeploymentProvider::class,         fn ($c) => new NetlifyDeploymentProvider($c->get(SettingsRepository::class)));
        $c->singleton(CloudflarePagesDeploymentProvider::class, fn ($c) => new CloudflarePagesDeploymentProvider($c->get(SettingsRepository::class)));
        $c->singleton(GenericWebhookDeploymentProvider::class,  fn ($c) => new GenericWebhookDeploymentProvider($c->get(SettingsRepository::class)));

        $c->singleton(DeploymentConditionEvaluator::class, fn ($c) => new DeploymentConditionEvaluator(
            $c->get(SettingsRepository::class),
        ));

        $c->singleton(DeploymentManager::class, fn ($c) => new DeploymentManager(
            $c->get(SettingsRepository::class),
            $c->get(DeploymentConditionEvaluator::class),
            $c->get(VercelDeploymentProvider::class),
            $c->get(NetlifyDeploymentProvider::class),
            $c->get(CloudflarePagesDeploymentProvider::class),
            $c->get(GenericWebhookDeploymentProvider::class),
        ));

        $c->singleton(DeploymentController::class, fn ($c) => new DeploymentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(DeploymentManager::class),
        ));

        // Auto-trigger deployment on post publish/update (when enabled in settings).
        add_action('transition_post_status', function (string $new, string $old, \WP_Post $post) use ($c): void {
            if ($new !== 'publish') {
                return;
            }

            if (! (bool) $c->get(SettingsRepository::class)->get('deploy_auto_trigger', false)) {
                return;
            }

            $target = (string) $c->get(SettingsRepository::class)->get('deploy_auto_target', 'all');
            $c->get(DeploymentManager::class)->trigger($target, [], $post);
        }, 10, 3);

        // ---------------------------------------------------------------
        // Collaborative Workflow & Editorial API (Phase 21)
        // ---------------------------------------------------------------
        $c->singleton(ScheduledContentManager::class, fn ($c) => new ScheduledContentManager(
            $c->get(SettingsRepository::class),
            $c->get(\TypeBlock\Realtime\RealtimeManager::class),
        ));

        $c->singleton(ContentApprovalWorkflow::class, fn ($c) => new ContentApprovalWorkflow(
            $c->get(SettingsRepository::class),
            $c->get(AuditLog::class),
            $c->get(\TypeBlock\Realtime\RealtimeManager::class),
            $c->get(\TypeBlock\Webhooks\WebhookDispatcher::class),
        ));

        $c->singleton(EditorialStateController::class, fn ($c) => new EditorialStateController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(AuditLog::class),
        ));

        $c->singleton(CollaborativeCommentController::class, fn ($c) => new CollaborativeCommentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\TypeBlock\Realtime\RealtimeManager::class),
        ));

        $c->singleton(ScheduledContentController::class, fn ($c) => new ScheduledContentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ScheduledContentManager::class),
        ));

        $c->singleton(ContentApprovalController::class, fn ($c) => new ContentApprovalController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ContentApprovalWorkflow::class),
        ));

        // Dispatch SSE post.scheduled event when a post enters "future" status.
        add_action('transition_post_status', function (string $new, string $old, \WP_Post $post) use ($c): void {
            $c->get(ScheduledContentManager::class)->onPostScheduled($new, $old, $post);
        }, 10, 3);

        // Editorial cache is handled by the consolidated hook above.

        // ---------------------------------------------------------------
        // Developer Portal & API Explorer (Phase 24)
        // ---------------------------------------------------------------
        $c->singleton(SdkCompatibilityChecker::class, fn ($c) => new SdkCompatibilityChecker(
            $c->get(\TypeBlock\OpenAPI\Generator::class),
            $c->get(SettingsRepository::class),
        ));

        $c->singleton(WebhookSimulator::class, fn ($c) => new WebhookSimulator(
            $c->get(SettingsRepository::class),
            $c->get(\TypeBlock\Webhooks\WebhookDispatcher::class),
        ));

        $c->singleton(DeveloperPortalController::class, fn ($c) => new DeveloperPortalController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\TypeBlock\OpenAPI\Generator::class),
            $c->get(SdkCompatibilityChecker::class),
            $c->get(WebhookSimulator::class),
        ));

        // Record the last deploy timestamp whenever a deployment is triggered.
        add_action('typeblock/deployment_triggered', function (string $provider, array $result) use ($c): void {
            if ($result['triggered'] ?? false) {
                update_option('typeblock_last_deploy_at', gmdate('c'), false);
            }
        }, 10, 2);

        // Developer portal cache is handled by the consolidated hook above.

        // ---------------------------------------------------------------
        // Content Syndication & Federation (Phase 23)
        // ---------------------------------------------------------------
        $c->singleton(SyndicationLog::class,    fn ($c) => new SyndicationLog($c->get(SettingsRepository::class)));
        $c->singleton(FederationManager::class, fn ($c) => new FederationManager($c->get(SettingsRepository::class)));
        $c->singleton(SyndicationPusher::class, fn ($c) => new SyndicationPusher(
            $c->get(SettingsRepository::class),
            $c->get(SyndicationLog::class),
        ));
        $c->singleton(ContentMirrorScheduler::class, fn ($c) => new ContentMirrorScheduler(
            $c->get(SettingsRepository::class),
            $c->get(FederationManager::class),
            $c->get(SyndicationLog::class),
            $c->get(CacheManager::class),
        ));
        $c->singleton(SyndicationController::class, fn ($c) => new SyndicationController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(SyndicationPusher::class),
            $c->get(FederationManager::class),
            $c->get(SyndicationLog::class),
        ));

        // Register cron hook for mirror scheduler.
        $c->get(ContentMirrorScheduler::class)->registerCron();

        // Syndication cache is handled by the consolidated hook above.

        // ---------------------------------------------------------------
        // Native Plugin Marketplace & Extension Registry (Phase 25)
        // ---------------------------------------------------------------
        $c->singleton(CapabilityAdvertisement::class, static fn () => new CapabilityAdvertisement());

        $c->singleton(TypeBlockCompatibilityStandard::class, fn ($c) => new TypeBlockCompatibilityStandard(
            $c->get(SettingsRepository::class),
        ));

        $c->singleton(ExtensionRegistry::class, fn ($c) => new ExtensionRegistry(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(CapabilityAdvertisement::class),
            $c->get(TypeBlockCompatibilityStandard::class),
        ));

        $c->singleton(ExtensionRegistryController::class, fn ($c) => new ExtensionRegistryController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ExtensionRegistry::class),
            $c->get(TypeBlockCompatibilityStandard::class),
        ));

        // Dispatch the typeblock/register_extension hook after all plugins are loaded
        // so third-party integrations can advertise their capabilities.
        add_action('plugins_loaded', fn () => $c->get(CapabilityAdvertisement::class)->dispatch(), 99);

        // Run compatibility audit on admin requests and store results for admin notices.
        add_action('admin_init', fn () => $c->get(TypeBlockCompatibilityStandard::class)->auditAndNotify());

        // Surface incompatibility notices in WP Admin.
        add_action('admin_notices', function () use ($c): void {
            $incompatible = $c->get(TypeBlockCompatibilityStandard::class)->getIncompatible();

            foreach ($incompatible as $slug => $item) {
                $name   = esc_html($item['manifest']['name'] ?? $slug);
                $reason = esc_html($item['reason']);
                echo "<div class='notice notice-warning'><p><strong>TypeBlock:</strong> {$name} may not be compatible with this version of TypeBlock. {$reason}</p></div>";
            }
        });

        // ---------------------------------------------------------------
        // GraphQL layer
        // ---------------------------------------------------------------
        $c->singleton(GraphQLManager::class, fn ($c) => new GraphQLManager(
            $c->get(PostTransformer::class),  $c->get(PageTransformer::class),
            $c->get(MenuTransformer::class),  $c->get(TermTransformer::class),
            $c->get(MediaTransformer::class),
        ));
        $c->singleton(GraphQLController::class, fn ($c) => new GraphQLController(
            $c->get(SettingsRepository::class), $c->get(CacheManager::class), $c->get(GraphQLManager::class),
        ));

        // ---------------------------------------------------------------
        // Realtime controller (premium — has Redis backend)
        // ---------------------------------------------------------------
        $c->singleton(RealtimeController::class, fn ($c) => new RealtimeController(
            $c->get(SettingsRepository::class), $c->get(CacheManager::class),
            $c->get(\TypeBlock\Realtime\RealtimeManager::class),
            $c->get(\TypeBlock\Auth\TokenManager::class),
            $c->get(\TypeBlock\Realtime\ChannelRegistry::class),
        ));

        // Upgraded Health controller (with audit log + metrics).
        $c->singleton(\TypeBlock\API\Controllers\HealthController::class, fn ($c) => new \TypeBlock\API\Controllers\HealthController(
            $c->get(SettingsRepository::class),  $c->get(CacheManager::class),
            $c->get(\TypeBlock\Auth\TokenManager::class), $c->get(\TypeBlock\Webhooks\WebhookDeliveryLog::class),
            $c->get(\TypeBlock\OpenAPI\Generator::class), $c->get(AuditLog::class),
            $c->get(MetricsCollector::class),
        ));

        // Upgraded WP-CLI (with audit + metrics + embeddings + editorial + deploy + syndication).
        $c->singleton(Commands::class, fn ($c) => new Commands(
            $c->get(CacheManager::class), $c->get(\TypeBlock\Auth\TokenManager::class),
            $c->get(\TypeBlock\OpenAPI\Generator::class), $c->get(\TypeBlock\SDK\TypeScriptSdkGenerator::class),
            $c->get(\TypeBlock\Webhooks\WebhookDispatcher::class), $c->get(AuditLog::class),
            $c->get(MetricsCollector::class), $c->get(ContentEmbeddingManager::class),
            $c->get(ScheduledContentManager::class), $c->get(ContentApprovalWorkflow::class),
            $c->get(DeploymentManager::class), $c->get(ContentMirrorScheduler::class),
            $c->get(SyndicationPusher::class),
        ));

        // Override Routes to include premium controllers.
        $c->singleton(\TypeBlock\API\Routes::class, fn ($c) => new \TypeBlock\API\Routes(
            $this->premiumControllers($c),
            $c->get(\TypeBlock\API\Middleware\BearerTokenAuthenticator::class),
            $c->get(LicenseManager::class),
            $c->get(TokenScopeValidator::class),
            $this->freeControllers($c),
        ));
    }

    /**
     * Full premium controller list = Free controllers + Premium controllers.
     *
     * @return array<int, object>
     */
    protected function premiumControllers(Container $c): array
    {
        return array_merge(
            $this->freeControllers($c),
            [
                $c->get(SemanticSearchController::class),
                $c->get(AiContentController::class),
                $c->get(DeploymentController::class),
                $c->get(SyndicationController::class),
                $c->get(DeveloperPortalController::class),
                $c->get(ExtensionRegistryController::class),
                $c->get(EditorialStateController::class),
                $c->get(CollaborativeCommentController::class),
                $c->get(ScheduledContentController::class),
                $c->get(ContentApprovalController::class),
                $c->get(MediaOptimizationController::class),
                $c->get(SdkEcosystemController::class),
                $c->get(ObservabilityController::class),
                $c->get(ContentModelingController::class),
                $c->get(GraphQLController::class),
                $c->get(RealtimeController::class),
            ]
        );
    }

    /**
     * Resolve the SSE backend: Redis when available, transient as fallback.
     */
    private function resolveSseBackend(Container $c): SseBackendInterface
    {
        $backend = (string) $c->get(SettingsRepository::class)->get('realtime_backend', 'transient');

        if ($backend === 'redis') {
            $redis = new RedisPubSubBackend($c->get(SettingsRepository::class));
            if ($redis->isAvailable()) {
                return $redis;
            }
        }

        return new TransientSseBackend();
    }
}
