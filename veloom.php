<?php

/**
 * Plugin Name:       veloom
 * Plugin URI:        https://veloom.co
 * Description:       WordPress everywhere. The headless WordPress connector for modern frontends — structured JSON APIs, a Gutenberg block transformer, ACF + Yoast SEO, live OpenAPI, a TypeScript SDK, preview tokens, sitemaps, and more.
 * Version:           1.0.4
 * Requires at least: 6.8
 * Requires PHP:      8.3
 * Author:            veloom
 * License:           AGPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/agpl-3.0.html
 * Text Domain:       veloom
 * Domain Path:       /languages
 *
 *
 * @package Veloom
 */

declare(strict_types=1);

// Prevent direct file access.
if (! defined('ABSPATH')) {
    exit;
}

// -------------------------------------------------------------------------
// Constants
// -------------------------------------------------------------------------
// VELOOM_VERSION    — SemVer (Major.Minor.Patch). Used in code, WordPress plugin
//                     header, update checks, and User-Agent strings.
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
define('VELOOM_EDITION', 'open');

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
    (new \Veloom\BootstrapFree(VELOOM_FILE))->boot();
}, 5);

// -------------------------------------------------------------------------
// Activation
// -------------------------------------------------------------------------
register_activation_hook(__FILE__, static function (): void {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    \Veloom\Auth\AuditLog::createTable();
    flush_rewrite_rules();
});

// -------------------------------------------------------------------------
// Deactivation
// -------------------------------------------------------------------------
register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook(\Veloom\Syndication\ContentMirrorScheduler::CRON_HOOK);
    wp_clear_scheduled_hook(\Veloom\AI\ContentEmbeddingManager::HOOK_EMBED_POST);
    wp_clear_scheduled_hook(\Veloom\Webhooks\WebhookDispatcher::HOOK_UNHEALTHY_EMAIL);
    wp_clear_scheduled_hook(\Veloom\Auth\AuditLog::PRUNE_CRON_HOOK);
    flush_rewrite_rules();
});

