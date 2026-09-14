<?php

declare(strict_types=1);

namespace Veloom\Auth;

use Veloom\Settings\SettingsRepository;

/**
 * Multi-tenant namespace isolation for WordPress Multisite.
 *
 * On a Multisite network each sub-site can carry its own independent
 * veloom configuration: token pool, CORS policy, rate limits, and
 * enabled features. This manager resolves the correct SettingsRepository
 * for the current site and provides helpers for cross-site token validation.
 *
 * When NOT running on Multisite this class is a no-op wrapper that always
 * returns the standard SettingsRepository — all behaviour is unchanged.
 *
 * Namespace isolation strategy
 * ----------------------------
 *  - Tokens are scoped per site via a site-ID prefix: `<siteId>:<tokenHash>`
 *  - Option keys are prefixed with `veloom_<siteId>_` when accessed
 *    via get_blog_option() on networks
 *  - Rate limit buckets include the site ID so sub-sites cannot exhaust
 *    each other's quotas
 */
final class MultiTenantManager
{
    /**
     * BUG-11 FIX: Do NOT cache the site ID in a property.
     *
     * WordPress Multisite allows code to call switch_to_blog() / restore_current_blog()
     * mid-request, which changes the value returned by get_current_blog_id(). A
     * cached property would return the pre-switch ID for all subsequent calls in
     * the same request, silently applying the wrong namespace to tokens, rate-limit
     * buckets and option keys.
     *
     * Calling get_current_blog_id() directly is cheap (it reads a global, no DB hit)
     * so there is no performance reason to cache it.
     */
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Returns true when running on a WordPress Multisite network with
     * multi-tenant isolation enabled in veloom settings.
     */
    public function isMultiTenantActive(): bool
    {
        return function_exists('is_multisite')
            && is_multisite()
            && (bool) $this->settings->get('enable_multisite_isolation', false);
    }

    /**
     * The current WordPress site ID (always 1 on single-site installs).
     *
     * BUG-11 FIX: Calls get_current_blog_id() every time instead of caching,
     * so the value reflects any switch_to_blog() / restore_current_blog() calls
     * that may have occurred since the last invocation.
     */
    public function currentSiteId(): int
    {
        if (! $this->isMultiTenantActive()) {
            return 1;
        }

        return function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 1;
    }

    /**
     * Namespace an option key with the current site ID when isolation is active.
     */
    public function namespaceKey(string $key): string
    {
        if (! $this->isMultiTenantActive() || $this->currentSiteId() === 1) {
            return $key;
        }

        return 'site' . $this->currentSiteId() . '_' . $key;
    }

    /**
     * Namespace a rate-limit bucket identifier with the current site ID.
     */
    public function namespaceBucket(string $bucket): string
    {
        if (! $this->isMultiTenantActive()) {
            return $bucket;
        }

        return 'site:' . $this->currentSiteId() . ':' . $bucket;
    }

    /**
     * Validate that a token belongs to the current site.
     *
     * On single-site or when isolation is off, all tokens are valid.
     *
     * @param array<string, mixed> $token
     */
    public function tokenBelongsToCurrentSite(array $token): bool
    {
        if (! $this->isMultiTenantActive()) {
            return true;
        }

        $tokenSite = (int) ($token['site_id'] ?? 1);

        return $tokenSite === $this->currentSiteId();
    }

    /**
     * Get the per-site REST namespace for multi-tenant installs.
     * Returns `veloom/v1` for site 1 (main site or single-site),
     * `veloom-<siteId>/v1` for sub-sites.
     */
    public function restNamespace(): string
    {
        if (! $this->isMultiTenantActive() || $this->currentSiteId() === 1) {
            return 'veloom/v1';
        }

        return 'veloom-' . $this->currentSiteId() . '/v1';
    }

    /**
     * Return a summary of per-site configurations for the network admin.
     *
     * @return array<int, array<string, mixed>>
     */
    public function networkSitesSummary(): array
    {
        if (! $this->isMultiTenantActive()) {
            return [];
        }

        $sites = function_exists('get_sites') ? get_sites(['number' => 100]) : [];

        return array_map(static function (\WP_Site $site): array {
            return [
                'siteId'  => (int) $site->blog_id,
                'name'    => (string) $site->blogname,
                'url'     => (string) $site->siteurl,
                'active'  => (bool) $site->public,
            ];
        }, is_array($sites) ? $sites : []);
    }
}
