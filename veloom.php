<?php

/**
 * Plugin Name:       veloom
 * Plugin URI:        https://veloom.co
 * Description:       WordPress everywhere. The headless WordPress connector for modern frontends — structured JSON APIs, a Gutenberg block transformer, ACF + Yoast SEO, live OpenAPI, a TypeScript SDK, preview tokens, sitemaps, and more. Premium unlocks edge delivery, omnichannel, enterprise caching, JWT/scoped auth, observability, GraphQL, and the full SDK ecosystem.
 * Version:           1.0.4
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            veloom
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       veloom
 * Domain Path:       /languages
 *
 * @fs_ignore /freemius, /vendor
 *
 * @fs_premium_only /src/AI, /src/API/Controllers/AiContentController.php, /src/API/Controllers/CollaborativeCommentController.php, /src/API/Controllers/ContentApprovalController.php, /src/API/Controllers/ContentModelingController.php, /src/API/Controllers/ContractsController.php, /src/API/Controllers/DeploymentController.php, /src/API/Controllers/DeveloperPortalController.php, /src/API/Controllers/EdgeController.php, /src/API/Controllers/EditorialStateController.php, /src/API/Controllers/ExtensionRegistryController.php, /src/API/Controllers/GraphQLController.php, /src/API/Controllers/MediaOptimizationController.php, /src/API/Controllers/ObservabilityController.php, /src/API/Controllers/OmnichannelController.php, /src/API/Controllers/RealtimeController.php, /src/API/Controllers/ScheduledContentController.php, /src/API/Controllers/SdkEcosystemController.php, /src/API/Controllers/SemanticSearchController.php, /src/API/Controllers/StudioController.php, /src/API/Controllers/SyndicationController.php, /src/Auth/AuditLog.php, /src/Auth/IpAccessControl.php, /src/Auth/JwtAuthenticator.php, /src/Auth/MultiTenantManager.php, /src/Auth/TokenScopeValidator.php, /src/BootstrapPremium.php, /src/CDN/CdnProviderInterface.php, /src/CDN/CdnPurgeManager.php, /src/CDN/Providers, /src/Cache/Adapters/MemcachedCacheAdapter.php, /src/Cache/Adapters/RedisCacheAdapter.php, /src/Content/BlockPatternLibrary.php, /src/Content/ContentDiffEngine.php, /src/Content/ContentRelationshipGraph.php, /src/Content/PostTypeRegistrar.php, /src/Content/SchemaDriftDetector.php, /src/Contracts/ContentContract.php, /src/Contracts/ContentContractEngine.php, /src/Contracts/ContractViolation.php, /src/Contracts/TypedContentRouter.php, /src/Deployment, /src/Developer, /src/Edge, /src/Editorial, /src/Extensions, /src/Fields/CarbonFieldsProvider.php, /src/Fields/Cmb2Provider.php, /src/Fields/FieldmanagerFieldProvider.php, /src/Fields/MetaBoxProvider.php, /src/Fields/PodsFieldProvider.php, /src/GraphQL, /src/License, /src/Media/BlurhashGenerator.php, /src/Media/CdnUrlRewriter.php, /src/Media/ImageTransformer.php, /src/Media/MediaTransformRequest.php, /src/Media/SrcsetGenerator.php, /src/Media/SvgSanitizer.php, /src/Media/VideoMetadataExtractor.php, /src/Multilingual/Providers, /src/Observability, /src/Omnichannel, /src/Realtime/RedisPubSubBackend.php, /src/SDK/AstroIntegrationGenerator.php, /src/SDK/BlockPreviewRenderer.php, /src/SDK/NextjsIntegrationGenerator.php, /src/SDK/NpmSdkPublisher.php, /src/SDK/NuxtModuleGenerator.php, /src/SDK/ReactHooksGenerator.php, /src/SDK/SdkPublishingWorkflow.php, /src/SDK/ZodSchemaGenerator.php, /src/SEO/Providers/AioSeoProvider.php, /src/SEO/Providers/RankMathSeoProvider.php, /src/SEO/Providers/SeoPressSeoProvider.php, /src/Settings/LicenseSettingsPage.php, /src/Studio, /src/Syndication
 *
 * @package Veloom
 */

declare(strict_types=1);

// Prevent direct file access.
if (! defined('ABSPATH')) {
    exit;
}

// -------------------------------------------------------------------------
// Edition detection (single-package model)
// -------------------------------------------------------------------------
//
// veloom ships as ONE codebase. Freemius' deployment generates two packages
// from it: the PREMIUM package keeps every file, and the FREE package has the
// @fs_premium_only paths above physically REMOVED (this is how the free /
// WordPress.org build is produced — we no longer strip locally with build.php).
//
// The edition is therefore detected at runtime by the physical presence of a
// premium sentinel that Freemius strips from the free package. When
// src/BootstrapPremium.php exists we are the Premium package; when it has been
// stripped we are the Free package. This is more robust than a hard-coded
// constant because it is impossible to get out of sync with what actually
// shipped, and every premium branch below is guarded by the same check so no
// premium class is ever referenced at runtime in the free package.
if (! defined('VELOOM_PREMIUM_LOADED')) {
    define('VELOOM_PREMIUM_LOADED', is_readable(__DIR__ . '/src/BootstrapPremium.php'));
}

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------
// VELOOM_VERSION    — SemVer (Major.Minor.Patch). Used in code, WordPress plugin
//                     header, Freemius, update checks, and User-Agent strings.
//                     Increment: Major on breaking API changes, Minor on quarterly
//                     feature releases, Patch on bugfixes.
// VELOOM_MARKETING_VERSION — CalVer quarter label (YYYY.Q) shown in the admin
//                     dashboard. E.g. "2027.1" = Q1 2027. Update alongside Minor
//                     bumps that mark a quarterly release.
define('VELOOM_VERSION',            '1.0.4');
define('VELOOM_MARKETING_VERSION',  '2026.4');
define('VELOOM_FILE',    __FILE__);
define('VELOOM_DIR',     plugin_dir_path(__FILE__));
define('VELOOM_URL',     plugin_dir_url(__FILE__));
define('VELOOM_EDITION', VELOOM_PREMIUM_LOADED ? 'premium' : 'free');

// -------------------------------------------------------------------------
// Autoloader
// -------------------------------------------------------------------------
if (! file_exists(VELOOM_DIR . 'vendor/autoload.php')) {
    add_action('admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>veloom:</strong> Composer dependencies are missing. ';
        echo 'Please run <code>composer install</code> inside the plugin directory.';
        echo '</p></div>';
    });
    return;
}

require_once VELOOM_DIR . 'vendor/autoload.php';

// -------------------------------------------------------------------------
// Boot
// -------------------------------------------------------------------------
add_action('plugins_loaded', static function (): void {

    // Freemius integration (freemium funnel: opt-in analytics + upgrade prompts
    // in Free; full paid activation + licensing + auto-updates in Premium).
    // No-ops when the vendored SDK is absent. Opt-in stays voluntary (Freemius
    // default), which keeps the Free build WordPress.org-compliant.
    // The FreemiusManager class is absent in the WP.org build (src/Freemius/ is
    // stripped to pass the automated scanner). Guard with class_exists() so the
    // WP.org edition boots cleanly without the SDK.
    $freemius = null;
    if (class_exists(\Veloom\Freemius\FreemiusManager::class)) {
        $freemius = new \Veloom\Freemius\FreemiusManager(VELOOM_FILE);
        $freemius->boot();
    }

    if (! VELOOM_PREMIUM_LOADED) {
        // ---- Free package: no premium code is present. ----
        (new \Veloom\BootstrapFree(VELOOM_FILE))->boot();
        return;
    }

    // ---- Premium package: full code present. ----
    // When Freemius is live it owns plugin updates end-to-end, so veloom's own
    // update checker stands down to avoid a double update source.
    if (! $freemius->isActive()) {
        veloom_register_self_update_checker();
    }

    $licenseManager = new \Veloom\License\LicenseManager();

    if (! $licenseManager->isPremiumActive()) {
        // Non-fatal notice; still boot in degraded mode so the License tab
        // remains reachable for activation.
        add_action('admin_notices', static function (): void {
            $activateUrl = esc_url(admin_url('options-general.php?page=veloom&tab=license'));
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo wp_kses(
                sprintf(
                    /* translators: %s = link to license activation page */
                    esc_html__('veloom Premium: No active license found. %s', 'veloom'),
                    '<a href="' . $activateUrl . '">' . esc_html__('Activate your license key', 'veloom') . '</a>'
                ),
                [ 'a' => [ 'href' => [] ] ]
            );
            echo '</p></div>';
        });
    }

    // Always boot Premium — the license gate is enforced per-feature via
    // per-endpoint permission callbacks and the Routes license wrapper.
    (new \Veloom\BootstrapPremium(VELOOM_FILE))->boot();

    $licenseManager->scheduleDailyCheck();
}, 5);

// -------------------------------------------------------------------------
// Activation
// -------------------------------------------------------------------------
register_activation_hook(__FILE__, static function (): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    // Premium-only DB tables. Guarded by the physical premium sentinel so this
    // reference is never reached (and the class never resolved) in the Free
    // package where src/Auth/AuditLog.php has been stripped.
    if (VELOOM_PREMIUM_LOADED) {
        \Veloom\Auth\AuditLog::createTable();
    }

    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Deactivation
// -------------------------------------------------------------------------
register_deactivation_hook(__FILE__, static function (): void {
    // Clear premium cron hooks. Guarded so the premium classes are never
    // referenced in the Free package (their files are stripped).
    if (VELOOM_PREMIUM_LOADED) {
        wp_clear_scheduled_hook(\Veloom\License\LicenseManager::CRON_HOOK);
        wp_clear_scheduled_hook(\Veloom\License\LicenseManager::RECHECK_NOW_HOOK);
        wp_clear_scheduled_hook(\Veloom\Syndication\ContentMirrorScheduler::CRON_HOOK);
        wp_clear_scheduled_hook(\Veloom\AI\ContentEmbeddingManager::HOOK_EMBED_POST);
        wp_clear_scheduled_hook(\Veloom\Webhooks\WebhookDispatcher::HOOK_UNHEALTHY_EMAIL);
        wp_clear_scheduled_hook(\Veloom\Auth\AuditLog::PRUNE_CRON_HOOK);
    }

    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Self-hosted update checker (Premium fallback when Freemius is inactive)
// -------------------------------------------------------------------------
if (! function_exists('veloom_register_self_update_checker')) {
    /**
     * Register veloom's own update checker against veloom.co. Called only in the
     * Premium package when Freemius is inactive.
     */
    function veloom_register_self_update_checker(): void
    {
        add_filter('update_plugins_veloom.co', static function (array|false $update, array $pluginData, string $url): array|false {
            unset($pluginData, $url);

            if ($update !== false) {
                return $update;
            }

            $response = wp_remote_get('https://veloom.co/api/updates/veloom-premium', [
                'timeout'   => 5,
                'sslverify' => true,
                'headers'   => [
                    'Accept'     => 'application/json',
                    'User-Agent' => 'veloom/' . VELOOM_VERSION . '; ' . home_url('/'),
                ],
            ]);

            if (is_wp_error($response)) {
                return false;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);

            if (! is_array($data) || empty($data['version'])) {
                return false;
            }

            if (version_compare((string) $data['version'], VELOOM_VERSION, '<=')) {
                return false;
            }

            return [
                'version'      => (string) $data['version'],
                'url'          => (string) ($data['details_url'] ?? 'https://veloom.co/changelog'),
                'package'      => (string) ($data['download_url'] ?? ''),
                'requires'     => '6.8',
                'requires_php' => '8.3',
                'tested'       => (string) ($data['tested_up_to'] ?? ''),
                'icons'        => ['1x' => VELOOM_URL . 'assets/admin/veloom-mark-white.svg'],
                'banners'      => [],
            ];
        }, 10, 3);
    }
}
