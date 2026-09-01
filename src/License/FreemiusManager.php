<?php

declare(strict_types=1);

namespace Veloom\License;

/**
 * Freemius integration (Premium only).
 *
 * veloom Premium uses Freemius as its Merchant of Record + WordPress licensing
 * and update backend (see docs/premium/LICENSE_MANAGER_PLAN.md). This class is a
 * thin, self-contained bridge between the Freemius WordPress SDK and veloom's
 * own premium gate:
 *
 *   Freemius SDK  ──►  FreemiusManager  ──►  veloom/premium_is_active filter
 *                                       └─►  veloom/premium_plan_names filter
 *                                              │
 *                                              ▼
 *                          LicenseManager::isPremiumActive()
 *                                              │
 *                                              ▼
 *                          Routes::wrapPremiumEndpoints()  (HTTP 402 gate)
 *
 * Design goals:
 *   - **Premium-only.** The Freemius SDK is vendored under `freemius/` and ships
 *     ONLY in the Premium build (build/build.php PREMIUM_PATHS). This file is in
 *     src/License, which is also premium-only, so it never runs in Free.
 *   - **Graceful when the SDK is absent.** Until the real SDK is vendored and the
 *     VELOOM_FS_* credentials are set, boot() is a no-op and the plugin keeps
 *     using the built-in `/api/licenses/*` contract unchanged. This keeps the
 *     test suite and both builds green before the account/SDK exist.
 *   - **No hard dependency on the SDK at load time.** We only touch Freemius
 *     functions/classes through `function_exists()` / dynamic calls, so the file
 *     is safe to autoload even when `freemius/start.php` has not been dropped in.
 *
 * Configuration: the live veloom product ID + public key are built in as
 * defaults (DEFAULT_ID / DEFAULT_PUBLIC_KEY), so no wp-config is needed in
 * production. To point a build at a different Freemius product (e.g. a staging
 * sandbox) override them in wp-config.php — see docs/guides/WP_CONFIG_GUIDE.md:
 *
 *   define('VELOOM_FS_ID',         '12345');            // overrides the default ID
 *   define('VELOOM_FS_PUBLIC_KEY', 'pk_xxxxxxxxxxxxx');  // overrides the default public key
 *
 * The integration only stays dormant if the vendored SDK (`freemius/start.php`)
 * is absent, in which case isPremiumActive() falls back to the built-in contract.
 */
final class FreemiusManager
{
    /** Unique identifier for veloom within the Freemius SDK. */
    private const SLUG = 'veloom-premium';

    /**
     * veloom's Freemius product ID and public key.
     *
     * These are the built-in defaults for the live veloom product. The Freemius
     * public key is public by design (it ships inside the distributed plugin),
     * so hard-coding it here is expected and safe. Both can still be overridden
     * per environment via the VELOOM_FS_ID / VELOOM_FS_PUBLIC_KEY constants
     * (e.g. to point a staging build at a Freemius sandbox product).
     */
    private const DEFAULT_ID         = '38183';
    private const DEFAULT_PUBLIC_KEY = 'pk_94960ea846cff3d50dfcd24dc8e7c';

    /** Premium trial length in days (14-day trial, no card required up front). */
    private const TRIAL_DAYS = 14;

    /**
     * Maps Freemius plan titles (as configured in the Freemius dashboard) to
     * veloom's internal plan allowlist slugs. Keys are matched case-insensitively.
     *
     * Keep the veloom-side slugs in sync with LicenseManager's allowlist and the
     * `veloom/premium_plan_names` filter default: solo | studio | scale (public),
     * lifetime | developer (internal-only).
     *
     * The left-hand keys are the Freemius dashboard plan titles; if you name the
     * plans differently in Freemius, add aliases here (e.g. 'solo plan' => 'solo').
     *
     * @var array<string, string>
     */
    private const PLAN_MAP = [
        'solo'      => 'solo',
        'studio'    => 'studio',
        'scale'     => 'scale',
        'lifetime'  => 'lifetime',
        'developer' => 'developer',
    ];

    /** The Freemius SDK instance, once booted. Untyped: the SDK class is external. */
    private mixed $fs = null;

    private bool $booted = false;

    /**
     * Absolute path to the plugin's main (premium) entry file, required by the
     * Freemius SDK's dynamic init.
     */
    public function __construct(private readonly string $pluginFile)
    {
    }

    /**
     * Resolve the Freemius product ID (wp-config override, else built-in default).
     */
    public static function productId(): string
    {
        if (defined('VELOOM_FS_ID') && (string) constant('VELOOM_FS_ID') !== '') {
            return (string) constant('VELOOM_FS_ID');
        }

        return self::DEFAULT_ID;
    }

    /**
     * Resolve the Freemius public key (wp-config override, else built-in default).
     */
    public static function publicKey(): string
    {
        if (defined('VELOOM_FS_PUBLIC_KEY') && (string) constant('VELOOM_FS_PUBLIC_KEY') !== '') {
            return (string) constant('VELOOM_FS_PUBLIC_KEY');
        }

        return self::DEFAULT_PUBLIC_KEY;
    }

    /**
     * Returns true when Freemius credentials are available (always true now that
     * the live product ID + public key are built in; still overridable). Kept as
     * a guard so a build could be shipped credential-less by blanking the
     * defaults + constants if ever needed.
     */
    public static function isConfigured(): bool
    {
        return self::productId() !== '' && self::publicKey() !== '';
    }

    /**
     * Whether the Freemius integration is live this request — i.e. configured
     * AND the SDK actually booted. Used by the entry file to hand plugin updates
     * over to Freemius (and stand down veloom's own update checker).
     */
    public function isActive(): bool
    {
        return $this->fs !== null;
    }

    /**
     * Boot the Freemius SDK and register the veloom premium-gate bridge.
     *
     * Safe to call unconditionally on premium boot: it no-ops when the SDK is
     * not vendored yet or the credentials are not configured.
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        if (! self::isConfigured()) {
            return;
        }

        $sdk = $this->loadSdk();
        if ($sdk === null) {
            return;
        }

        $this->fs = $this->init();

        if ($this->fs === null) {
            return;
        }

        // Bridge: let Freemius own the premium decision. Returning a strict bool
        // short-circuits LicenseManager::isPremiumActive(); returning null defers
        // to the built-in contract (e.g. transient SDK error).
        add_filter('veloom/premium_is_active', function ($current) {
            $decision = $this->decideActive();

            return $decision === null ? $current : $decision;
        }, 10, 1);

        // Ensure the mapped Freemius plan slug is part of the allowlist so any
        // downstream code reading the plan name agrees with the gate.
        add_filter('veloom/premium_plan_names', function (array $plans): array {
            $slug = $this->planSlug();
            if ($slug !== '' && ! in_array($slug, $plans, true)) {
                $plans[] = $slug;
            }

            return $plans;
        }, 10, 1);
    }

    /**
     * Locate and load the vendored Freemius SDK entrypoint.
     *
     * The official SDK is vendored at `freemius/start.php` relative to the
     * plugin root. Returns the SDK bootstrap path when available, or null when
     * the SDK has not been dropped in yet (integration stays dormant).
     */
    private function loadSdk(): ?string
    {
        // Already loaded (e.g. another Freemius-powered plugin on the same site).
        if (function_exists('fs_dynamic_init')) {
            return 'loaded';
        }

        $dir   = defined('VELOOM_DIR') ? (string) constant('VELOOM_DIR') : dirname($this->pluginFile) . '/';
        $start = rtrim($dir, '/') . '/freemius/start.php';

        if (! is_readable($start)) {
            return null;
        }

        require_once $start;

        return function_exists('fs_dynamic_init') ? $start : null;
    }

    /**
     * Initialise the Freemius SDK instance for veloom Premium.
     *
     * Uses the VELOOM_FS_* constants. Returns the instance, or null on failure.
     */
    private function init(): mixed
    {
        if (! function_exists('fs_dynamic_init')) {
            return null;
        }

        try {
            // @phpstan-ignore-next-line — external SDK function.
            return fs_dynamic_init([
                'id'                => self::productId(),
                'slug'              => self::SLUG,
                'type'              => 'plugin',
                'public_key'        => self::publicKey(),
                'is_premium'        => true,
                'is_premium_only'   => true,
                'has_addons'        => false,
                'has_paid_plans'    => true,
                // 14-day trial, no payment method required up front.
                'trial'             => [
                    'days'               => self::TRIAL_DAYS,
                    'is_require_payment' => false,
                ],
                'menu'              => [
                    'slug'    => 'veloom',
                    'account' => true,
                    'contact' => false,
                    'support' => false,
                    'parent'  => ['slug' => 'options-general.php'],
                ],
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Decide whether Premium is active according to Freemius.
     *
     * @return bool|null true/false when Freemius can answer; null to defer to the
     *                   built-in contract (e.g. SDK unavailable this request).
     */
    public function decideActive(): ?bool
    {
        if ($this->fs === null) {
            return null;
        }

        try {
            // can_use_premium_code__premium_only() is the SDK's canonical
            // "paying/trial with premium code" check; fall back to is_paying().
            if (method_exists($this->fs, 'can_use_premium_code')) {
                return (bool) $this->fs->can_use_premium_code();
            }

            if (method_exists($this->fs, 'is_paying')) {
                return (bool) $this->fs->is_paying();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Resolve the current Freemius plan mapped to a veloom allowlist slug.
     * Returns '' when unknown/none.
     */
    public function planSlug(): string
    {
        if ($this->fs === null) {
            return '';
        }

        try {
            if (! method_exists($this->fs, 'get_plan')) {
                return '';
            }

            $plan = $this->fs->get_plan();
            $name = is_object($plan) && isset($plan->name) ? (string) $plan->name : '';

            return $this->mapPlan($name);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Map a Freemius plan name to a veloom allowlist slug (case-insensitive).
     * Unknown names return '' so they never silently grant access.
     */
    public function mapPlan(string $freemiusPlanName): string
    {
        $key = strtolower(trim($freemiusPlanName));

        return self::PLAN_MAP[$key] ?? '';
    }

    /**
     * The booted SDK instance, or null when dormant. Exposed for wiring/tests.
     */
    public function instance(): mixed
    {
        return $this->fs;
    }
}
