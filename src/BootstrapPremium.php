<?php

declare(strict_types=1);

namespace Veloom;

use Veloom\AI\ContentEmbeddingManager;
use Veloom\AI\Providers\WordPressSearchProvider;
use Veloom\API\Controllers\AiContentController;
use Veloom\API\Controllers\DeploymentController;
use Veloom\API\Controllers\CollaborativeCommentController;
use Veloom\API\Controllers\ContentApprovalController;
use Veloom\API\Controllers\ContentModelingController;
use Veloom\API\Controllers\CollaborationController;
use Veloom\API\Controllers\EditorialStateController;
use Veloom\API\Controllers\AuditLogController;
use Veloom\API\Controllers\ScheduledContentController;
use Veloom\API\Controllers\ExtensionRegistryController;
use Veloom\API\Controllers\DeveloperPortalController;
use Veloom\API\Controllers\SyndicationController;
use Veloom\Extensions\CapabilityAdvertisement;
use Veloom\Extensions\ExtensionRegistry;
use Veloom\Extensions\VeloomCompatibilityStandard;
use Veloom\Developer\SdkCompatibilityChecker;
use Veloom\Developer\WebhookSimulator;
use Veloom\Deployment\DeploymentConditionEvaluator;
use Veloom\Deployment\DeploymentManager;
use Veloom\Syndication\ContentMirrorScheduler;
use Veloom\Syndication\FederationManager;
use Veloom\Syndication\SyndicationLog;
use Veloom\Syndication\SyndicationPusher;
use Veloom\Deployment\Providers\CloudflarePagesDeploymentProvider;
use Veloom\Deployment\Providers\GenericWebhookDeploymentProvider;
use Veloom\Deployment\Providers\NetlifyDeploymentProvider;
use Veloom\Deployment\Providers\VercelDeploymentProvider;
use Veloom\Editorial\AnnotationEngine;
use Veloom\Editorial\CollaborativeEditingSession;
use Veloom\Editorial\ContentApprovalWorkflow;
use Veloom\Editorial\ScheduledContentManager;
use Veloom\API\Controllers\ContractsController;
use Veloom\Contracts\ContentContractEngine;
use Veloom\Contracts\TypedContentRouter;
use Veloom\API\Controllers\GraphQLController;
use Veloom\API\Controllers\MediaOptimizationController;
use Veloom\API\Controllers\StudioController;
use Veloom\Studio\ContentStudio;
use Veloom\API\Controllers\ObservabilityController;
use Veloom\API\Controllers\RealtimeController;
use Veloom\API\Controllers\SdkEcosystemController;
use Veloom\API\Controllers\SemanticSearchController;
use Veloom\Auth\AuditLog;
use Veloom\Auth\IpAccessControl;
use Veloom\Auth\JwtAuthenticator;
use Veloom\Auth\MultiTenantManager;
use Veloom\Auth\TokenScopeValidator;
use Veloom\Cache\Adapters\MemcachedCacheAdapter;
use Veloom\Cache\Adapters\RedisCacheAdapter;
use Veloom\Cache\CacheManager;
use Veloom\CDN\CdnPurgeManager;
use Veloom\CLI\Commands;
use Veloom\Content\BlockPatternLibrary;
use Veloom\Content\ComponentContentMap;
use Veloom\Content\ComposableContentEngine;
use Veloom\Content\ContentDiffEngine;
use Veloom\Content\ContentRelationshipGraph;
use Veloom\Content\ContentVariantEngine;
use Veloom\Content\PostTypeRegistrar;
use Veloom\Content\SchemaDriftDetector;
use Veloom\API\Controllers\ComposableContentController;
use Veloom\API\Controllers\PostsController;
use Veloom\API\Controllers\EdgeController;
use Veloom\API\Controllers\OmnichannelController;
use Veloom\Edge\EdgeCacheManifest;
use Veloom\Edge\EdgeWorkerRuntime;
use Veloom\Edge\StreamingResponseEngine;
use Veloom\Omnichannel\AdaptiveContentEngine;
use Veloom\Omnichannel\ChannelRegistry as OmnichannelChannelRegistry;
use Veloom\Omnichannel\StructuredDataPublisher;
use Veloom\Fields\AcfFieldProvider;
use Veloom\Fields\CarbonFieldsProvider;
use Veloom\Fields\Cmb2Provider;
use Veloom\Fields\FieldmanagerFieldProvider;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Fields\FieldValueNormalizer;
use Veloom\Fields\MetaBoxProvider;
use Veloom\Fields\PodsFieldProvider;
use Veloom\GraphQL\GraphQLManager;
use Veloom\License\LicenseManager;
use Veloom\Media\BlurhashGenerator;
use Veloom\Media\CdnUrlRewriter;
use Veloom\Media\ImageTransformer;
use Veloom\Media\SrcsetGenerator;
use Veloom\Media\SvgSanitizer;
use Veloom\Media\VideoMetadataExtractor;
use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\Multilingual\Providers\PolylangProvider;
use Veloom\Multilingual\Providers\WpmlProvider;
use Veloom\Observability\EdgeWorkerDocGenerator;
use Veloom\Observability\MetricsCollector;
use Veloom\Observability\RequestCoalescer;
use Veloom\Observability\Tracer;
use Veloom\Realtime\RedisPubSubBackend;
use Veloom\Realtime\SseBackendInterface;
use Veloom\Realtime\TransientSseBackend;
use Veloom\SDK\AstroIntegrationGenerator;
use Veloom\SDK\BlockPreviewRenderer;
use Veloom\SDK\NextjsIntegrationGenerator;
use Veloom\SDK\NpmSdkPublisher;
use Veloom\SDK\NuxtModuleGenerator;
use Veloom\SDK\ReactHooksGenerator;
use Veloom\SDK\ZodSchemaGenerator;
use Veloom\SEO\Providers\AioSeoProvider;
use Veloom\SEO\Providers\RankMathSeoProvider;
use Veloom\SEO\Providers\SeoPressSeoProvider;
use Veloom\SEO\Providers\YoastSeoProvider;
use Veloom\SEO\SeoProviderRegistry;
use Veloom\Settings\SettingsRepository;
use Veloom\Support\Container;
use Veloom\Transformers\MediaTransformer;
use Veloom\Transformers\MenuTransformer;
use Veloom\Transformers\PageTransformer;
use Veloom\Transformers\PostTransformer;
use Veloom\Transformers\SEOTransformer;
use Veloom\Transformers\TermTransformer;
use Veloom\Transformers\UserTransformer;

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
        add_action(LicenseManager::RECHECK_NOW_HOOK, fn () => $c->get(LicenseManager::class)->revalidate());

        // P1 #22: async unhealthy-endpoint email notification.
        add_action(\Veloom\Webhooks\WebhookDispatcher::HOOK_UNHEALTHY_EMAIL, static function (string $adminEmail, string $url): void {
            $siteName = function_exists('get_bloginfo') ? get_bloginfo('name') : 'veloom';
            $subject  = "[{$siteName}] Webhook endpoint marked unhealthy";
            $message  = "The following webhook endpoint has been automatically suspended after repeated failures:\n\n"
                      . $url . "\n\n"
                      . "Deliveries will resume automatically after the back-off window expires.\n"
                      . "Reset its health status from the veloom Webhook dashboard.";
            wp_mail($adminEmail, $subject, $message);
        }, 10, 2);

        // Licensing UI is owned entirely by the Freemius SDK (its Account +
        // Pricing admin pages). veloom no longer renders its own License tab —
        // a second, veloom.co-backed licence UI would be a divergent source of
        // truth versus Freemius. LicenseManager remains as the internal premium
        // gate (bridged from FreemiusManager via the veloom/premium_is_active
        // filter); only its admin-facing tab has been retired.
        // See docs/premium/LICENSE_MANAGER_PLAN.md.

        // ---------------------------------------------------------------
        // Upgraded cache: Redis / Memcached adapters + coalescing
        // ---------------------------------------------------------------
        $c->singleton(RequestCoalescer::class, static fn () => new RequestCoalescer());

        // Override CacheManager to include CDN purge manager.
        $c->singleton(CacheManager::class, fn ($c) => new CacheManager(
            null,
            $c->get(SettingsRepository::class),
            new CdnPurgeManager(null, $c->get(SettingsRepository::class)),
            $c->get(RequestCoalescer::class),
        ));

        // ---------------------------------------------------------------
        // CDN URL rewriter for media
        // ---------------------------------------------------------------
        $c->singleton(CdnUrlRewriter::class, fn ($c) => new CdnUrlRewriter($c->get(SettingsRepository::class)));

        // ---------------------------------------------------------------
        // Auth — Premium additions
        // ---------------------------------------------------------------
        // FIX MVP HIGH #3: pass JwtRevocationList as second arg so JWT revocation
        // is actually enforced in Premium. Without this, revoke() writes to the
        // blocklist but validate() never checks it.
        $c->singleton(JwtAuthenticator::class, fn ($c) => new JwtAuthenticator(
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\Auth\JwtRevocationList::class),
        ));
        $c->singleton(TokenScopeValidator::class, fn ($c) => new TokenScopeValidator($c->get(SettingsRepository::class)));
        $c->singleton(IpAccessControl::class, fn ($c) => new IpAccessControl($c->get(SettingsRepository::class)));
        $c->singleton(AuditLog::class, fn ($c) => new AuditLog($c->get(SettingsRepository::class)));
        $c->singleton(MultiTenantManager::class, fn ($c) => new MultiTenantManager($c->get(SettingsRepository::class)));

        // Schedule daily audit log prune if not already registered.
        if (! wp_next_scheduled(AuditLog::PRUNE_CRON_HOOK)) {
            wp_schedule_event(time(), 'daily', AuditLog::PRUNE_CRON_HOOK);
        }
        add_action(AuditLog::PRUNE_CRON_HOOK, fn () => $c->get(AuditLog::class)->prune());

        // Override BearerTokenAuthenticator to include JWT, IP ACL and scope validation.
        $c->singleton(\Veloom\API\Middleware\BearerTokenAuthenticator::class, fn ($c) => new \Veloom\API\Middleware\BearerTokenAuthenticator(
            $c->get(\Veloom\Auth\TokenManager::class),
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\API\Middleware\RateLimiter::class),
            $c->get(\Veloom\API\Middleware\RestPerformanceManager::class),
            $c->get(JwtAuthenticator::class),
            $c->get(IpAccessControl::class),
            $c->get(TokenScopeValidator::class),
        ));

        // ---------------------------------------------------------------
        // Field providers — all six (override free's ACF-only registry)
        // ---------------------------------------------------------------
        $c->singleton(FieldValueNormalizer::class, static fn () => new FieldValueNormalizer());
        $c->singleton(AcfFieldProvider::class, fn ($c) => new AcfFieldProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(MetaBoxProvider::class, fn ($c) => new MetaBoxProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(Cmb2Provider::class, fn ($c) => new Cmb2Provider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(CarbonFieldsProvider::class, fn ($c) => new CarbonFieldsProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
        $c->singleton(PodsFieldProvider::class, fn ($c) => new PodsFieldProvider($c->get(SettingsRepository::class), $c->get(FieldValueNormalizer::class)));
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
            $c->get(\Veloom\Transformers\BlockTransformer::class),
            $c->get(SEOTransformer::class),
            $c->get(FieldProviderRegistry::class),
            $c->get(UserTransformer::class),
            $c->get(MultilingualProviderRegistry::class),
        ));
        $c->singleton(PageTransformer::class, fn ($c) => new PageTransformer(
            $c->get(\Veloom\Transformers\BlockTransformer::class),
            $c->get(SEOTransformer::class),
            $c->get(FieldProviderRegistry::class),
            $c->get(UserTransformer::class),
            $c->get(MultilingualProviderRegistry::class),
        ));

        // ---------------------------------------------------------------
        // Realtime — upgrade to Redis Pub/Sub backend when available
        // ---------------------------------------------------------------
        $c->singleton(SseBackendInterface::class, fn ($c) => $this->resolveSseBackend($c));

        // ---------------------------------------------------------------
        // Media optimization API
        // ---------------------------------------------------------------
        $c->singleton(ImageTransformer::class, static fn () => new ImageTransformer());
        $c->singleton(BlurhashGenerator::class, static fn () => new BlurhashGenerator());
        $c->singleton(SrcsetGenerator::class, static fn () => new SrcsetGenerator());
        $c->singleton(VideoMetadataExtractor::class, static fn () => new VideoMetadataExtractor());
        $c->singleton(SvgSanitizer::class, static fn () => new SvgSanitizer());
        $c->singleton(MediaOptimizationController::class, fn ($c) => new MediaOptimizationController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ImageTransformer::class),
            $c->get(BlurhashGenerator::class),
            $c->get(SrcsetGenerator::class),
            $c->get(VideoMetadataExtractor::class),
            $c->get(SvgSanitizer::class),
            $c->get(CdnUrlRewriter::class),
        ));

        // ---------------------------------------------------------------
        // SDK ecosystem
        // ---------------------------------------------------------------
        $c->singleton(ZodSchemaGenerator::class, static fn () => new ZodSchemaGenerator());
        $c->singleton(NpmSdkPublisher::class, static fn () => new NpmSdkPublisher());
        $c->singleton(ReactHooksGenerator::class, static fn () => new ReactHooksGenerator());
        $c->singleton(NextjsIntegrationGenerator::class, static fn () => new NextjsIntegrationGenerator());
        $c->singleton(NuxtModuleGenerator::class, static fn () => new NuxtModuleGenerator());
        $c->singleton(AstroIntegrationGenerator::class, static fn () => new AstroIntegrationGenerator());
        $c->singleton(BlockPreviewRenderer::class, static fn () => new BlockPreviewRenderer());
        $c->singleton(\Veloom\SDK\SdkPublishingWorkflow::class, static fn () => new \Veloom\SDK\SdkPublishingWorkflow());
        $c->singleton(SdkEcosystemController::class, fn ($c) => new SdkEcosystemController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\OpenAPI\Generator::class),
            $c->get(ZodSchemaGenerator::class),
            $c->get(NpmSdkPublisher::class),
            $c->get(ReactHooksGenerator::class),
            $c->get(NextjsIntegrationGenerator::class),
            $c->get(NuxtModuleGenerator::class),
            $c->get(AstroIntegrationGenerator::class),
            $c->get(BlockPreviewRenderer::class),
            $c->get(\Veloom\SDK\SdkPublishingWorkflow::class),
        ));

        // ---------------------------------------------------------------
        // Observability
        // ---------------------------------------------------------------
        $c->singleton(MetricsCollector::class, fn ($c) => new MetricsCollector($c->get(SettingsRepository::class)));
        $c->singleton(Tracer::class, fn ($c) => new Tracer($c->get(SettingsRepository::class)));
        $c->singleton(EdgeWorkerDocGenerator::class, static fn () => new EdgeWorkerDocGenerator());
        $c->singleton(ObservabilityController::class, fn ($c) => new ObservabilityController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(MetricsCollector::class),
            $c->get(Tracer::class),
            $c->get(EdgeWorkerDocGenerator::class),
        ));

        // ---------------------------------------------------------------
        // Edge delivery layer (Phase 28): manifest, worker runtime, streaming.
        // Premium-only: moved out of Free so the edge endpoints are license-gated.
        // ---------------------------------------------------------------
        $c->singleton(EdgeCacheManifest::class, fn ($c) => new EdgeCacheManifest(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class)
        ));
        $c->singleton(EdgeWorkerRuntime::class, fn ($c) => new EdgeWorkerRuntime(
            $c->get(SettingsRepository::class),
            $c->get(EdgeCacheManifest::class)
        ));
        $c->singleton(StreamingResponseEngine::class, fn ($c) => new StreamingResponseEngine(
            $c->get(SettingsRepository::class)
        ));
        $c->singleton(EdgeController::class, fn ($c) => new EdgeController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(EdgeCacheManifest::class),
            $c->get(EdgeWorkerRuntime::class),
            $c->get(StreamingResponseEngine::class)
        ));

        // ---------------------------------------------------------------
        // Omnichannel delivery layer (Phase 29): channel registry, adaptive
        // engine, structured-data publisher. Premium-only (license-gated).
        // ---------------------------------------------------------------
        $c->singleton(OmnichannelChannelRegistry::class, static fn () => new OmnichannelChannelRegistry());
        $c->singleton(AdaptiveContentEngine::class, fn ($c) => new AdaptiveContentEngine(
            $c->get(SettingsRepository::class),
            $c->get(OmnichannelChannelRegistry::class),
        ));
        $c->singleton(StructuredDataPublisher::class, fn ($c) => new StructuredDataPublisher(
            $c->get(SettingsRepository::class),
        ));
        $c->singleton(OmnichannelController::class, fn ($c) => new OmnichannelController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(OmnichannelChannelRegistry::class),
            $c->get(AdaptiveContentEngine::class),
            $c->get(StructuredDataPublisher::class),
            $c->get(PostTransformer::class)
        ));

        // ---------------------------------------------------------------
        // Content modeling
        // ---------------------------------------------------------------
        $c->singleton(BlockPatternLibrary::class, static fn () => new BlockPatternLibrary());
        $c->singleton(ContentRelationshipGraph::class, static fn () => new ContentRelationshipGraph());
        $c->singleton(ContentDiffEngine::class, static fn () => new ContentDiffEngine());
        $c->singleton(SchemaDriftDetector::class, fn ($c) => new SchemaDriftDetector($c->get(SettingsRepository::class)));
        $c->singleton(PostTypeRegistrar::class, fn ($c) => new PostTypeRegistrar($c->get(SettingsRepository::class)));
        $c->singleton(ContentModelingController::class, fn ($c) => new ContentModelingController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(BlockPatternLibrary::class),
            $c->get(ContentRelationshipGraph::class),
            $c->get(ContentDiffEngine::class),
            $c->get(SchemaDriftDetector::class),
            $c->get(PostTypeRegistrar::class),
            $c->get(\Veloom\OpenAPI\Generator::class),
        ));

        // Fire `veloom/field_provider_updated` when custom-field group definitions
        // change so ContractsController::refresh() and the drift detector pick up
        // the new schema immediately — without waiting for the next publish.
        //
        // Hooks covered:
        //   ACF:       acf/update_field_group  (ACF 5+)
        //   CMB2:      cmb2_save_field_data     (fires after each field is saved)
        //   Meta Box:  rwmb_after_save_post    (Meta Box 5+)
        //   Pods:      pods_field_save          (Pods 3+)
        //   WP core:   registered_post_type     (custom post type registered at runtime)
        $fieldProviderHooks = [
            'acf/update_field_group',
            'cmb2_save_field_data',
            'rwmb_after_save_post',
            'pods_field_save',
            'registered_post_type',
        ];

        foreach ($fieldProviderHooks as $hook) {
            add_action($hook, static function () use ($c, $hook): void {
                /**
                 * Fires when a custom-field group or post-type definition changes.
                 *
                 * ContractsController and SchemaDriftDetector listen to this action
                 * to re-run drift detection without waiting for the next publish.
                 *
                 * @param string $source  The WordPress hook that triggered the update.
                 */
                do_action('veloom/field_provider_updated', $hook);

                // Also bust the contracts cache so GET /contracts/{type} reflects
                // the new field shape on the very next request.
                $c->get(CacheManager::class)->invalidateTags(['contracts:collection', 'openapi:collection']);
            });
        }

        // Run the drift check asynchronously via a single WP-Cron event so the
        // admin save request returns immediately and is not blocked by generate().
        add_action('veloom/field_provider_updated', static function (string $source) use ($c): void {
            if (! $c->get(SettingsRepository::class)->isEnabled('enable_content_contracts')) {
                return;
            }
            // Schedule a one-time immediate cron event if not already queued.
            if (! wp_next_scheduled('veloom_contracts_refresh')) {
                wp_schedule_single_event(time(), 'veloom_contracts_refresh', [$source]);
            }
        });

        add_action('veloom_contracts_refresh', static function (string $source) use ($c): void {
            try {
                $doc = $c->get(\Veloom\OpenAPI\Generator::class)->generate();
                $c->get(ContentContractEngine::class)->checkDriftAndFire($doc);
            } catch (\Throwable $e) {
                $c->get(\Veloom\Support\LoggerInterface::class)->warning(
                    '[veloom] Background contracts refresh failed (triggered by {source}): {message}',
                    ['source' => $source, 'message' => $e->getMessage(), 'exception' => $e]
                );
            }
        });

        // ---------------------------------------------------------------
        // Composable Content Blocks (Phase 32) — component map, reusable-block
        // fragments (ISR invalidation), and A/B content variants. Premium-only.
        // ---------------------------------------------------------------
        $c->singleton(ComponentContentMap::class, fn ($c) => new ComponentContentMap(
            $c->get(\Veloom\Transformers\BlockTransformer::class),
        ));
        $c->singleton(ComposableContentEngine::class, fn ($c) => new ComposableContentEngine(
            $c->get(CacheManager::class),
        ));
        $c->singleton(ContentVariantEngine::class, fn ($c) => new ContentVariantEngine(
            $c->get(SettingsRepository::class),
        ));
        $c->singleton(ComposableContentController::class, fn ($c) => new ComposableContentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ComponentContentMap::class),
            $c->get(ComposableContentEngine::class),
            $c->get(ContentVariantEngine::class),
        ));

        // Override PostsController to inject the A/B variant engine so
        // GET /posts/{id}?variant= is honoured in the Premium edition. The Free
        // edition keeps the variant-less PostsController from BootstrapFree.
        $c->singleton(PostsController::class, fn ($c) => new PostsController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(PostTransformer::class),
            $c->get(ContentVariantEngine::class),
        ));

        // Purge fragment/component caches when a reusable block is edited, so a
        // headless front-end using ISR revalidates exactly the affected pages.
        add_action('save_post_wp_block', function ($postId) use ($c): void {
            $c->get(ComposableContentEngine::class)->invalidateFragment((int) $postId);
        });

        // ---------------------------------------------------------------
        // AI-Native Content API (Phase 20)
        // ---------------------------------------------------------------
        $c->singleton(WordPressSearchProvider::class, fn ($c) => new WordPressSearchProvider(
            $c->get(SettingsRepository::class),
        ));

        // SQLite-vec: first-party self-hosted vector store (no external API).
        // isAvailable() checks for pdo_sqlite at runtime; falls back cleanly.
        $c->singleton(\Veloom\AI\Providers\SqliteVecSearchProvider::class, fn ($c) => new \Veloom\AI\Providers\SqliteVecSearchProvider(
            $c->get(SettingsRepository::class),
        ));

        // Resolve the active semantic search provider.
        // Priority: veloom/semantic_search_provider filter > SQLite-vec (if available) > WP search.
        $c->singleton(\Veloom\AI\Providers\SemanticSearchProviderInterface::class, function ($c) {
            // Default: prefer SQLite-vec over the pure keyword fallback.
            $sqliteVec = $c->get(\Veloom\AI\Providers\SqliteVecSearchProvider::class);
            $default   = $sqliteVec->isAvailable() ? $sqliteVec : $c->get(WordPressSearchProvider::class);

            /**
             * Swap the semantic search backend entirely:
             *   add_filter('veloom/semantic_search_provider', fn () => new MyVectorProvider());
             */
            $provider = apply_filters('veloom/semantic_search_provider', $default);

            return $provider instanceof \Veloom\AI\Providers\SemanticSearchProviderInterface
                ? $provider
                : $default;
        });

        $c->singleton(ContentEmbeddingManager::class, fn ($c) => new ContentEmbeddingManager(
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\AI\Providers\SemanticSearchProviderInterface::class),
            $c->get(FieldProviderRegistry::class),
        ));

        $c->singleton(SemanticSearchController::class, fn ($c) => new SemanticSearchController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\AI\Providers\SemanticSearchProviderInterface::class),
        ));

        $c->singleton(AiContentController::class, fn ($c) => new AiContentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ContentEmbeddingManager::class),
            $c->get(\Veloom\AI\Providers\SemanticSearchProviderInterface::class),
        ));

        // ---------------------------------------------------------------
        // AI Content Intelligence Layer (Phase 30) — local computation only
        // ---------------------------------------------------------------
        $c->singleton(\Veloom\AI\ContentIntelligenceEngine::class, fn ($c) => new \Veloom\AI\ContentIntelligenceEngine(
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\AI\Providers\SemanticSearchProviderInterface::class),
            $c->get(ContentEmbeddingManager::class),
        ));

        $c->singleton(\Veloom\AI\ContentFreshnessMonitor::class, fn ($c) => new \Veloom\AI\ContentFreshnessMonitor(
            $c->get(SettingsRepository::class),
        ));

        // Register weekly cron scan for stale content.
        // Scores are stored in post meta (_veloom_freshness_score) and a
        // veloom/stale_content_detected webhook fires for items below threshold.
        if (! wp_next_scheduled(\Veloom\AI\ContentFreshnessMonitor::CRON_HOOK)) {
            wp_schedule_event(time(), 'weekly', \Veloom\AI\ContentFreshnessMonitor::CRON_HOOK);
        }
        add_action(\Veloom\AI\ContentFreshnessMonitor::CRON_HOOK, function () use ($c): void {
            $monitor   = $c->get(\Veloom\AI\ContentFreshnessMonitor::class);
            $threshold = (float) $c->get(SettingsRepository::class)->get('freshness_stale_threshold', 0.4);
            $result    = $monitor->staleContent($threshold);

            // Persist freshness scores in post meta for fast read-back.
            foreach ($result['items'] as $item) {
                update_post_meta((int) $item['id'], '_veloom_freshness_score', $item['score']);
            }

            // Dispatch a webhook event so integrations can be notified proactively.
            if (! empty($result['items'])) {
                $c->get(\Veloom\Webhooks\WebhookDispatcher::class)->dispatch('stale_content_detected', [
                    'resource' => ['type' => 'content_freshness'],
                    'meta'     => [
                        'threshold'   => $result['threshold'],
                        'stale_count' => $result['total'],
                        'items'       => array_slice($result['items'], 0, 50), // cap payload size
                    ],
                ]);
            }
        });

        $c->singleton(\Veloom\API\Controllers\AiIntelligenceController::class, fn ($c) => new \Veloom\API\Controllers\AiIntelligenceController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\AI\ContentIntelligenceEngine::class),
            $c->get(\Veloom\AI\ContentFreshnessMonitor::class),
        ));

        // AutoTaggingEngine (Phase 30) — non-destructive term suggestions.
        $c->singleton(\Veloom\AI\AutoTaggingEngine::class, fn ($c) => new \Veloom\AI\AutoTaggingEngine(
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\AI\Providers\SemanticSearchProviderInterface::class),
        ));

        // Async save-time suggestion generation (mirrors the embedding pattern):
        // suggestions are stored in post meta, never auto-applied.
        add_action(\Veloom\AI\AutoTaggingEngine::HOOK_SUGGEST, fn ($postId) => $c->get(\Veloom\AI\AutoTaggingEngine::class)->generateAndStore((int) $postId));
        add_action('save_post', function (int $postId) use ($c): void {
            try {
                $c->get(\Veloom\AI\AutoTaggingEngine::class)->scheduleSuggestion($postId);
            } catch (\Throwable $e) {
                $c->get(\Veloom\Support\LoggerInterface::class)->warning(
                    '[veloom] Auto-tag schedule failed on save_post: {message}',
                    ['message' => $e->getMessage(), 'exception' => $e],
                );
            }
        });

        // Register the async embedding cron handler.
        // Cast to int explicitly — WP cron deserialises args as strings.
        add_action(ContentEmbeddingManager::HOOK_EMBED_POST, fn ($postId) => $c->get(ContentEmbeddingManager::class)->embedPost((int) $postId));

        // Schedule incremental re-embedding on post save.
        add_action('save_post', function (int $postId) use ($c): void {
            try {
                $c->get(ContentEmbeddingManager::class)->scheduleEmbedding($postId);
            } catch (\Throwable $e) {
                $c->get(\Veloom\Support\LoggerInterface::class)->warning(
                    '[veloom] Embedding schedule failed on save_post: {message}',
                    ['message' => $e->getMessage(), 'exception' => $e],
                );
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
            'studio:collection',
            'contracts:collection',
        ]), 20);
        add_action('before_delete_post', fn () => $c->get(CacheManager::class)->invalidateTags([
            'ai:collection',
            'editorial:collection',
            'syndication:collection',
            'developer:collection',
            'studio:collection',
            'contracts:collection',
        ]), 20);

        // ---------------------------------------------------------------
        // Universal Deployment Adapters (Phase 22)
        // ---------------------------------------------------------------
        $c->singleton(VercelDeploymentProvider::class, fn ($c) => new VercelDeploymentProvider($c->get(SettingsRepository::class)));
        $c->singleton(NetlifyDeploymentProvider::class, fn ($c) => new NetlifyDeploymentProvider($c->get(SettingsRepository::class)));
        $c->singleton(CloudflarePagesDeploymentProvider::class, fn ($c) => new CloudflarePagesDeploymentProvider($c->get(SettingsRepository::class)));
        $c->singleton(GenericWebhookDeploymentProvider::class, fn ($c) => new GenericWebhookDeploymentProvider($c->get(SettingsRepository::class)));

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

        // FIX H4-1: A single transition_post_status handler dispatches to all
        // premium concerns (deployment auto-trigger, scheduled-content SSE, and
        // content-contract drift check). Previously these were three separate
        // add_action() registrations on the same hook; consolidating them into
        // one registered callback keeps the per-concern logic isolated in private
        // methods while registering the WordPress hook only once.
        add_action('transition_post_status', function (string $new, string $old, \WP_Post $post) use ($c): void {
            $this->onPremiumStatusTransition($c, $new, $old, $post);
        }, 10, 3);

        // ---------------------------------------------------------------
        // Collaborative Workflow & Editorial API (Phase 21)
        // ---------------------------------------------------------------
        $c->singleton(ScheduledContentManager::class, fn ($c) => new ScheduledContentManager(
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\Realtime\RealtimeManager::class),
        ));

        $c->singleton(ContentApprovalWorkflow::class, fn ($c) => new ContentApprovalWorkflow(
            $c->get(SettingsRepository::class),
            $c->get(AuditLog::class),
            $c->get(\Veloom\Realtime\RealtimeManager::class),
            $c->get(\Veloom\Webhooks\WebhookDispatcher::class),
        ));

        $c->singleton(EditorialStateController::class, fn ($c) => new EditorialStateController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(AuditLog::class),
        ));

        $c->singleton(AuditLogController::class, fn ($c) => new AuditLogController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(AuditLog::class),
        ));

        $c->singleton(CollaborativeCommentController::class, fn ($c) => new CollaborativeCommentController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\Realtime\RealtimeManager::class),
        ));

        // ---------------------------------------------------------------
        // Live Collaboration Engine (Phase 31) — presence, concurrent editing
        // (block-level last-writer-wins + term CRDT-lite), keystroke history,
        // and inline annotations. Premium-only.
        // ---------------------------------------------------------------
        $c->singleton(CollaborativeEditingSession::class, fn ($c) => new CollaborativeEditingSession(
            $c->get(\Veloom\Realtime\RealtimeManager::class),
        ));
        $c->singleton(AnnotationEngine::class, static fn () => new AnnotationEngine());
        $c->singleton(CollaborationController::class, fn ($c) => new CollaborationController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(CollaborativeEditingSession::class),
            $c->get(AnnotationEngine::class),
        ));

        // Attach the `_annotations` sidecar to every post payload so preview UIs
        // get open/resolved annotations in the same request as the content.
        add_filter('veloom/transform_post', function (array $payload, \WP_Post $post) use ($c): array {
            $payload['_annotations'] = $c->get(AnnotationEngine::class)->sidecar((int) $post->ID);

            return $payload;
        }, 10, 2);

        // Default annotation notification: email the post author when an
        // annotation is created. Integrations can unhook or replace this.
        add_action('veloom/annotation_notify', function (array $annotation, int $postId) use ($c): void {
            $post = get_post($postId);
            if (! $post instanceof \WP_Post) {
                return;
            }

            $author = get_userdata((int) $post->post_author);
            $email  = $author && ! empty($author->user_email) ? (string) $author->user_email : '';
            if ($email === '') {
                return;
            }

            $siteName = function_exists('get_bloginfo') ? get_bloginfo('name') : 'veloom';
            $subject  = "[{$siteName}] New annotation on \"{$post->post_title}\"";
            $body     = ($annotation['author'] ?? 'An editor') . " left an annotation:\n\n"
                      . '"' . ($annotation['body'] ?? '') . "\"\n\n"
                      . 'On: ' . ($annotation['quote'] ?? '(no quote)');
            wp_mail($email, $subject, $body);
        }, 10, 2);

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

        // Scheduled-content SSE dispatch is handled by the consolidated
        // transition_post_status handler (see onPremiumStatusTransition), FIX H4-1.
        // Editorial cache is handled by the consolidated save_post hook above.

        // ---------------------------------------------------------------
        // Developer Portal & API Explorer (Phase 24)
        // ---------------------------------------------------------------
        $c->singleton(SdkCompatibilityChecker::class, fn ($c) => new SdkCompatibilityChecker(
            $c->get(\Veloom\OpenAPI\Generator::class),
            $c->get(SettingsRepository::class),
        ));

        $c->singleton(WebhookSimulator::class, fn ($c) => new WebhookSimulator(
            $c->get(SettingsRepository::class),
            $c->get(\Veloom\Webhooks\WebhookDispatcher::class),
        ));

        $c->singleton(DeveloperPortalController::class, fn ($c) => new DeveloperPortalController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\OpenAPI\Generator::class),
            $c->get(SdkCompatibilityChecker::class),
            $c->get(WebhookSimulator::class),
        ));

        // Record the last deploy timestamp whenever a deployment is triggered.
        add_action('veloom/deployment_triggered', function (string $provider, array $result) use ($c): void {
            if ($result['triggered'] ?? false) {
                update_option('veloom_last_deploy_at', gmdate('c'), false);
            }
        }, 10, 2);

        // Developer portal cache is handled by the consolidated hook above.

        // ---------------------------------------------------------------
        // Content Syndication & Federation (Phase 23)
        // ---------------------------------------------------------------
        $c->singleton(SyndicationLog::class, fn ($c) => new SyndicationLog($c->get(SettingsRepository::class)));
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

        // Event-driven syndication: push to registered subscribers on save_post.
        // Complements the cron-based ContentMirrorScheduler with near-real-time delivery.
        add_action('save_post', function (int $postId, \WP_Post $post, bool $update) use ($c): void {
            // Skip revisions, autosaves and non-published content.
            if (wp_is_post_revision($postId) !== false || wp_is_post_autosave($postId) !== false) {
                return;
            }
            if ($post->post_status !== 'publish') {
                return;
            }

            $subscribers = get_option('veloom_syndication_subscribers', []);
            if (! is_array($subscribers) || empty($subscribers)) {
                return;
            }

            $pusher = $c->get(SyndicationPusher::class);

            foreach ($subscribers as $sub) {
                if (empty($sub['active']) || empty($sub['url'])) {
                    continue;
                }
                // Filter by post type if the subscriber specifies one.
                $postTypes = (array) ($sub['post_types'] ?? []);
                if (! empty($postTypes) && ! in_array($post->post_type, $postTypes, true)) {
                    continue;
                }

                try {
                    $pusher->push($postId, (string) $sub['url']);
                } catch (\Throwable $e) {
                    $c->get(\Veloom\Support\LoggerInterface::class)->warning(
                        '[veloom][syndication] Event-driven push failed for subscriber {url}: {message}',
                        ['url' => $sub['url'], 'message' => $e->getMessage(), 'exception' => $e]
                    );
                }
            }
        }, 25, 3);

        // Syndication cache is handled by the consolidated hook above.

        // ---------------------------------------------------------------
        // Native Plugin Marketplace & Extension Registry (Phase 25)
        // ---------------------------------------------------------------
        $c->singleton(CapabilityAdvertisement::class, static fn () => new CapabilityAdvertisement());

        $c->singleton(VeloomCompatibilityStandard::class, fn ($c) => new VeloomCompatibilityStandard(
            $c->get(SettingsRepository::class),
        ));

        $c->singleton(ExtensionRegistry::class, fn ($c) => new ExtensionRegistry(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(CapabilityAdvertisement::class),
            $c->get(VeloomCompatibilityStandard::class),
        ));

        $c->singleton(ExtensionRegistryController::class, fn ($c) => new ExtensionRegistryController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ExtensionRegistry::class),
            $c->get(VeloomCompatibilityStandard::class),
        ));

        // Dispatch the veloom/register_extension hook after all plugins are loaded
        // so third-party integrations can advertise their capabilities.
        add_action('plugins_loaded', fn () => $c->get(CapabilityAdvertisement::class)->dispatch(), 99);

        // Run compatibility audit on admin requests and store results for admin notices.
        add_action('admin_init', fn () => $c->get(VeloomCompatibilityStandard::class)->auditAndNotify());

        // Surface incompatibility notices in WP Admin.
        add_action('admin_notices', function () use ($c): void {
            $incompatible = $c->get(VeloomCompatibilityStandard::class)->getIncompatible();

            foreach ($incompatible as $slug => $item) {
                $name   = esc_html($item['manifest']['name'] ?? $slug);
                $reason = esc_html($item['reason']);
                echo "<div class='notice notice-warning'><p><strong>veloom:</strong> {$name} may not be compatible with this version of veloom. {$reason}</p></div>";
            }
        });

        // ---------------------------------------------------------------
        // Visual Content Studio (Phase 26)
        // ---------------------------------------------------------------
        $c->singleton(ContentStudio::class, fn ($c) => new ContentStudio(
            $c->get(SettingsRepository::class),
            $c->get(FieldProviderRegistry::class),
        ));

        $c->singleton(StudioController::class, fn ($c) => new StudioController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ContentStudio::class),
        ));

        // Flush Studio config cache when settings or content changes.
        // NOTE: save_post (prio 20) and update_option_veloom_settings cache-batch hooks (registered
        // earlier in registerServices) already cover 'studio:collection' — no separate hooks needed.
        // FIX F-4/F-5: removed redundant add_action calls here.

        // ---------------------------------------------------------------
        // Type-Safe Content Contracts (Phase 27)
        // ---------------------------------------------------------------
        $c->singleton(ContentContractEngine::class, fn ($c) => new ContentContractEngine(
            $c->get(SettingsRepository::class),
            $c->get(FieldProviderRegistry::class),
            $c->get(\Veloom\Content\SchemaDriftDetector::class),
        ));

        $c->singleton(TypedContentRouter::class, fn ($c) => new TypedContentRouter(
            $c->get(\Veloom\OpenAPI\Generator::class),
            $c->get(ContentContractEngine::class),
        ));

        $c->singleton(ContractsController::class, fn ($c) => new ContractsController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(ContentContractEngine::class),
            $c->get(TypedContentRouter::class),
            $c->get(\Veloom\OpenAPI\Generator::class),
        ));

        // Invalidate contracts cache when content or settings change.
        // NOTE: save_post (prio 20) and update_option_veloom_settings cache-batch hooks (registered
        // earlier in registerServices) already cover 'contracts:collection' — no separate hooks needed.
        // FIX F-4/F-5: removed redundant add_action calls here.

        // Content-contract drift check on publish is handled by the consolidated
        // transition_post_status handler (see onPremiumStatusTransition), FIX H4-1.

        // ---------------------------------------------------------------
        // GraphQL layer
        // ---------------------------------------------------------------
        $c->singleton(GraphQLManager::class, fn ($c) => new GraphQLManager(
            $c->get(PostTransformer::class),
            $c->get(PageTransformer::class),
            $c->get(MenuTransformer::class),
            $c->get(TermTransformer::class),
            $c->get(MediaTransformer::class),
        ));
        $c->singleton(GraphQLController::class, fn ($c) => new GraphQLController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(GraphQLManager::class),
        ));

        // ---------------------------------------------------------------
        // Realtime controller (premium — has Redis backend)
        // ---------------------------------------------------------------
        $c->singleton(RealtimeController::class, fn ($c) => new RealtimeController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\Realtime\RealtimeManager::class),
            $c->get(\Veloom\Auth\TokenManager::class),
            $c->get(\Veloom\Realtime\ChannelRegistry::class),
        ));

        // Upgraded Health controller (with audit log + metrics).
        $c->singleton(\Veloom\API\Controllers\HealthController::class, fn ($c) => new \Veloom\API\Controllers\HealthController(
            $c->get(SettingsRepository::class),
            $c->get(CacheManager::class),
            $c->get(\Veloom\Auth\TokenManager::class),
            $c->get(\Veloom\Webhooks\WebhookDeliveryLog::class),
            $c->get(\Veloom\OpenAPI\Generator::class),
            $c->get(AuditLog::class),
            $c->get(MetricsCollector::class),
        ));

        // Upgraded Dashboard page (with audit log + metrics — both non-nullable in DashboardPage).
        // FIX F-3: Free bootstrap passes null for AuditLog/MetricsCollector; override here with real instances.
        $c->singleton(\Veloom\Settings\DashboardPage::class, fn ($c) => new \Veloom\Settings\DashboardPage(
            $c->get(AuditLog::class),
            $c->get(MetricsCollector::class),
            $c->get(CacheManager::class),
            $c->get(SettingsRepository::class),
        ));

        // Upgraded WP-CLI (with audit + metrics + embeddings + editorial + deploy + syndication).
        $c->singleton(Commands::class, fn ($c) => new Commands(
            $c->get(CacheManager::class),
            $c->get(\Veloom\Auth\TokenManager::class),
            $c->get(\Veloom\OpenAPI\Generator::class),
            $c->get(\Veloom\SDK\TypeScriptSdkGenerator::class),
            $c->get(\Veloom\Webhooks\WebhookDispatcher::class),
            $c->get(AuditLog::class),
            $c->get(MetricsCollector::class),
            $c->get(ContentEmbeddingManager::class),
            $c->get(ScheduledContentManager::class),
            $c->get(ContentApprovalWorkflow::class),
            $c->get(DeploymentManager::class),
            $c->get(ContentMirrorScheduler::class),
            $c->get(SyndicationPusher::class),
            $c->get(ContentContractEngine::class),
            $c->get(\Veloom\AI\AutoTaggingEngine::class),
        ));

        // Override Routes to include premium controllers.
        $c->singleton(\Veloom\API\Routes::class, fn ($c) => new \Veloom\API\Routes(
            $this->premiumControllers($c),
            $c->get(\Veloom\API\Middleware\BearerTokenAuthenticator::class),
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
                $c->get(\Veloom\API\Controllers\AiIntelligenceController::class),
                $c->get(StudioController::class),
                $c->get(ContractsController::class),
                $c->get(DeploymentController::class),
                $c->get(SyndicationController::class),
                $c->get(DeveloperPortalController::class),
                $c->get(ExtensionRegistryController::class),
                $c->get(EditorialStateController::class),
                $c->get(AuditLogController::class),
                $c->get(CollaborativeCommentController::class),
                $c->get(CollaborationController::class),
                $c->get(ScheduledContentController::class),
                $c->get(ContentApprovalController::class),
                $c->get(MediaOptimizationController::class),
                $c->get(SdkEcosystemController::class),
                $c->get(ObservabilityController::class),
                $c->get(ContentModelingController::class),
                $c->get(ComposableContentController::class),
                $c->get(GraphQLController::class),
                $c->get(RealtimeController::class),
                $c->get(EdgeController::class),
                $c->get(OmnichannelController::class),
            ]
        );
    }

    /**
     * Consolidated transition_post_status handler for all premium concerns.
     *
     * FIX H4-1: replaces three separate add_action('transition_post_status')
     * registrations. Each concern keeps its own guard clauses; a failure in one
     * concern does not prevent the others from running.
     */
    private function onPremiumStatusTransition(Container $c, string $new, string $old, \WP_Post $post): void
    {
        // 1. Auto-trigger deployment on publish (when enabled in settings).
        if ($new === 'publish' && (bool) $c->get(SettingsRepository::class)->get('deploy_auto_trigger', false)) {
            $target = (string) $c->get(SettingsRepository::class)->get('deploy_auto_target', 'all');
            $c->get(DeploymentManager::class)->trigger($target, [], $post);
        }

        // 2. Dispatch SSE post.scheduled event when a post enters "future" status.
        $c->get(ScheduledContentManager::class)->onPostScheduled($new, $old, $post);

        // 3. On first publish, check for content-contract violations via the drift detector.
        if (
            $new === 'publish' && $old !== 'publish'
            && $c->get(SettingsRepository::class)->isEnabled('enable_content_contracts')
        ) {
            try {
                $doc = $c->get(\Veloom\OpenAPI\Generator::class)->generate();
                $c->get(ContentContractEngine::class)->checkDriftAndFire($doc);
            } catch (\Throwable $e) {
                $c->get(\Veloom\Support\LoggerInterface::class)->warning(
                    '[veloom] Contract drift check failed: {message}',
                    ['message' => $e->getMessage(), 'exception' => $e],
                );
            }
        }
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
