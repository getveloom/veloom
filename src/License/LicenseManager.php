<?php

declare(strict_types=1);

namespace Veloom\License;

/**
 * veloom Premium License Manager.
 *
 * Handles license key validation, activation, deactivation, and status
 * caching against the veloom licensing API.
 *
 * Validation flow:
 *   1. Admin enters license key in Settings → veloom → License
 *   2. activate() sends key + site URL to the licensing API
 *   3. API response is cached as a WordPress option (LicenseStatus)
 *   4. isPremiumActive() is checked on every premium feature gate
 *   5. A daily cron (and a background single-event recheck on stale cache)
 *      re-validates silently. When the server reports valid:false, the cached
 *      status is dropped immediately so revocations take effect at once rather
 *      than lingering for the full 24 h cache window.
 *
 * Security:
 *   - The raw license key is stored encrypted (XOR + base64) in the DB.
 *     This prevents casual scraping but is NOT military-grade; real
 *     protection lives server-side in the licensing API.
 *   - All API calls use HTTPS and verify the TLS certificate.
 *   - Status checks are cached for 24 h to avoid hammering the API.
 */
final class LicenseManager
{
    public const OPTION_KEY        = 'veloom_license';
    public const STATUS_OPTION_KEY = 'veloom_license_status';
    public const CRON_HOOK         = 'veloom_license_check';
    /** Single-event hook for immediate background re-validation (avoids duplicating the daily cron). */
    public const RECHECK_NOW_HOOK  = 'veloom_license_recheck_now';

    /** Default licensing API base. Override with the VELOOM_LICENSE_API_BASE constant (e.g. for staging). */
    private const API_BASE    = 'https://veloom.co/api/licenses';
    private const CACHE_TTL   = DAY_IN_SECONDS;
    private const TIMEOUT     = 10;

    /**
     * Resolve the licensing API base URL.
     *
     * Allows pointing the client at a staging licensing server via a
     * wp-config.php constant, mirroring the VELOOM_JWT_SECRET pattern.
     * Falls back to the production endpoint when the constant is absent
     * or not a non-empty string.
     */
    private function apiBase(): string
    {
        if (defined('VELOOM_LICENSE_API_BASE')) {
            $override = (string) constant('VELOOM_LICENSE_API_BASE');

            if ($override !== '') {
                return rtrim($override, '/');
            }
        }

        return self::API_BASE;
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Returns true when a valid, active Premium license is present.
     * This is the primary gate used by all premium feature guards.
     *
     * Provider bridge: the `veloom/premium_is_active` filter can short-circuit
     * this decision. It receives `null` by default; a provider integration
     * (e.g. the Freemius SDK via FreemiusManager) may return a strict bool to
     * take over the licensing decision entirely. Any non-null return is cast to
     * bool and used as-is, bypassing the built-in cached-status contract. When
     * the filter returns null (default), the built-in contract logic below runs
     * unchanged, so the existing `/api/licenses/*` path and its tests are intact.
     */
    public function isPremiumActive(): bool
    {
        $override = apply_filters('veloom/premium_is_active', null, $this);

        if ($override !== null) {
            return (bool) $override;
        }

        $status = $this->getCachedStatus();

        // P0 #10: allowlist known premium plans instead of blocklisting 'free'.
        // Any unknown plan value (null, '', 'trial_expired') must NOT grant access.
        $premiumPlans = (array) apply_filters('veloom/premium_plan_names', ['solo', 'studio', 'scale', 'lifetime', 'developer']);

        return $status !== null
            && $status['valid'] === true
            && in_array($status['plan'] ?? '', $premiumPlans, true);
    }

    /**
     * Returns the stored license key (decrypted), or empty string.
     */
    public function getLicenseKey(): string
    {
        $stored = (string) get_option(self::OPTION_KEY, '');

        return $stored !== '' ? $this->decrypt($stored) : '';
    }

    /**
     * Returns the full cached status array, or null when no status is stored.
     *
     * @return array<string, mixed>|null
     */
    public function getStatus(): ?array
    {
        return $this->getCachedStatus();
    }

    /**
     * Activate a license key for this site.
     * Stores the key and caches the API response.
     *
     * @return array{success: bool, message: string, status: array<string, mixed>|null}
     */
    public function activate(string $licenseKey): array
    {
        $licenseKey = trim($licenseKey);

        if ($licenseKey === '') {
            return ['success' => false, 'message' => __('Please enter a license key.', 'veloom'), 'status' => null];
        }

        $response = $this->apiRequest('activate', [
            'license_key' => $licenseKey,
            'site_url'    => home_url('/'),
            'plugin'      => 'veloom-premium',
        ]);

        if ($response === null) {
            return [
                'success' => false,
                'message' => __('Could not connect to the veloom licensing server. Please try again later.', 'veloom'),
                'status'  => null,
            ];
        }

        if (! ($response['valid'] ?? false)) {
            return [
                'success' => false,
                'message' => (string) ($response['message'] ?? __('Invalid license key.', 'veloom')),
                'status'  => $response,
            ];
        }

        // Persist key + status.
        update_option(self::OPTION_KEY, $this->encrypt($licenseKey), false);
        $this->cacheStatus($response);
        $this->scheduleDailyCheck();

        return [
            'success' => true,
            'message' => __('License activated successfully. Thank you for using veloom Pro!', 'veloom'),
            'status'  => $response,
        ];
    }

    /**
     * Deactivate the current license for this site.
     *
     * @return array{success: bool, message: string}
     */
    public function deactivate(): array
    {
        $key = $this->getLicenseKey();

        if ($key !== '') {
            $this->apiRequest('deactivate', [
                'license_key' => $key,
                'site_url'    => home_url('/'),
                'plugin'      => 'veloom-premium',
            ]);
        }

        delete_option(self::OPTION_KEY);
        delete_option(self::STATUS_OPTION_KEY);
        wp_clear_scheduled_hook(self::CRON_HOOK);

        return [
            'success' => true,
            'message' => __('License deactivated. You can now use this key on a different site.', 'veloom'),
        ];
    }

    /**
     * Re-validate the current license key silently (called by daily cron).
     */
    public function revalidate(): void
    {
        $key = $this->getLicenseKey();

        if ($key === '') {
            return;
        }

        $response = $this->apiRequest('validate', [
            'license_key' => $key,
            'site_url'    => home_url('/'),
            'plugin'      => 'veloom-premium',
        ]);

        if ($response === null) {
            // Offline / server error — keep the existing cache (stale-while-revalidate).
            return;
        }

        // Fast revocation: when the server explicitly reports the license as
        // no longer valid (refund, cancellation, revocation, expiry), drop the
        // cached status immediately instead of letting the 24 h stale window
        // keep granting access. isPremiumActive() denies as soon as this runs.
        if (! ($response['valid'] ?? false)) {
            delete_option(self::STATUS_OPTION_KEY);

            return;
        }

        $this->cacheStatus($response);
    }

    /**
     * Schedule (or re-schedule) the daily background validation cron.
     */
    public function scheduleDailyCheck(): void
    {
        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    // -----------------------------------------------------------------------
    // Internal helpers
    // -----------------------------------------------------------------------

    /**
     * @param array<string, string> $body
     * @return array<string, mixed>|null
     */
    private function apiRequest(string $endpoint, array $body): ?array
    {
        $url = $this->apiBase() . '/' . $endpoint;

        $response = wp_remote_post($url, [
            'timeout'   => self::TIMEOUT,
            'sslverify' => true,
            'headers'   => [
                'Content-Type' => 'application/json',
                'Accept'       => 'application/json',
                // P0 #9: guard against undefined constant before plugin boot.
                'User-Agent'   => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.1') . '; ' . home_url('/'),
            ],
            'body'      => (string) wp_json_encode($body),
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = wp_remote_retrieve_body($response);

        if ($code < 200 || $code >= 500) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getCachedStatus(): ?array
    {
        $raw = get_option(self::STATUS_OPTION_KEY, null);

        if (! is_array($raw)) {
            return null;
        }

        // Expire after CACHE_TTL seconds.
        $cachedAt = (int) ($raw['_cached_at'] ?? 0);

        if ((time() - $cachedAt) > self::CACHE_TTL) {
            // Trigger a silent re-validation in the background only when no
            // recheck is already pending — prevents duplicate cron entries
            // under high traffic when many requests hit a stale cache simultaneously.
            if (! wp_next_scheduled(self::RECHECK_NOW_HOOK)) {
                wp_schedule_single_event(time() + 5, self::RECHECK_NOW_HOOK);
            }
            // Return the stale status rather than blocking the request.
            return $raw;
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $status
     */
    private function cacheStatus(array $status): void
    {
        $status['_cached_at'] = time();
        update_option(self::STATUS_OPTION_KEY, $status, false);
    }

    /**
     * Lightweight obfuscation — not a security mechanism.
     * Real protection is enforced server-side by the licensing API.
     */
    private function encrypt(string $value): string
    {
        $salt = (string) wp_salt('auth');
        $key  = substr(hash('sha256', $salt, true), 0, 32);

        // Guard: if key is empty (e.g. fresh install before wp-config is written),
        // return the value as-is rather than XOR-ing with an empty key (no-op).
        if ($key === '') {
            return base64_encode($value);
        }

        $xor = '';
        for ($i = 0; $i < strlen($value); $i++) {
            $xor .= $value[$i] ^ $key[$i % strlen($key)];
        }

        return base64_encode($xor);
    }

    private function decrypt(string $stored): string
    {
        $raw  = (string) base64_decode($stored, true);
        $salt = (string) wp_salt('auth');
        $key  = substr(hash('sha256', $salt, true), 0, 32);

        // Guard: if key is empty, the value was stored as plain base64.
        if ($key === '') {
            return $raw;
        }

        $out = '';
        for ($i = 0; $i < strlen($raw); $i++) {
            $out .= $raw[$i] ^ $key[$i % strlen($key)];
        }

        return $out;
    }
}
