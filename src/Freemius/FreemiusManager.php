<?php

declare(strict_types=1);

namespace Veloom\Freemius;

/**
 * Freemius integration — shipped in BOTH editions.
 *
 * veloom uses one Freemius product for the whole freemium funnel:
 *
 *   - **Free** (WordPress.org): the SDK runs in freemium mode. Usage tracking is
 *     strictly **opt-in** (Freemius default — the plugin never phones home unless
 *     the admin explicitly opts in), which keeps it WordPress.org-compliant. It
 *     powers analytics for opted-in users, the upgrade/pricing prompts, and lead
 *     capture — but unlocks no paid features.
 *   - **Premium** (veloom.co / Freemius): same product with `is_premium => true`
 *     so paid plans + licensing + auto-updates activate.
 *
 * The edition is taken from the VELOOM_EDITION constant defined in the entry
 * file (`free` | `premium`).
 *
 *   Freemius SDK  ──►  FreemiusManager  ──►  veloom/premium_is_active filter
 *                                       └─►  veloom/premium_plan_names filter
 *                                              │
 *                                              ▼
 *                          LicenseManager::isPremiumActive()  (Premium gate)
 *
 * Design goals:
 *   - **Graceful when the SDK is absent.** If `freemius/start.php` is not present
 *     (or credentials are blank), boot() is a no-op and the plugin behaves exactly
 *     as before. This keeps the unit tests and both builds green.
 *   - **No hard dependency on the SDK at load time.** Freemius functions/classes
 *     are only touched through `function_exists()` / dynamic calls, so the file
 *     is safe to autoload even without the SDK.
 *
 * Configuration: the live veloom product ID + public key are built in as
 * defaults, so no wp-config is needed in production. Override for a staging
 * sandbox via VELOOM_FS_ID / VELOOM_FS_PUBLIC_KEY (see docs/guides/WP_CONFIG_GUIDE.md).
 */
final class FreemiusManager
{
    /** Freemius product slug (shared by both editions). */
    private const SLUG = 'veloom';

    /**
     * veloom's Freemius product ID and public key.
     *
     * The Freemius public key is public by design (it ships inside the
     * distributed plugin), so hard-coding it here is expected and safe. Both can
     * be overridden per environment via the VELOOM_FS_ID / VELOOM_FS_PUBLIC_KEY
     * constants (e.g. to point a staging build at a Freemius sandbox product).
     */
    private const DEFAULT_ID         = '38183';
    private const DEFAULT_PUBLIC_KEY = 'pk_94960ea846cff3d50dfcd24dc8e7c';

    /** Premium trial length in days (no card required up front). */
    private const TRIAL_DAYS = 14;

    /**
     * Maps Freemius plan titles (as configured in the Freemius dashboard) to
     * veloom's internal plan allowlist slugs. Matched case-insensitively.
     *
     * Keep in sync with LicenseManager's allowlist / the `veloom/premium_plan_names`
     * default: solo | studio | scale (public), lifetime | developer (internal).
     * If plans are titled differently in Freemius, add aliases (e.g. 'solo plan').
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
     * @param string $pluginFile Absolute path to the plugin's main entry file.
     */
    public function __construct(private readonly string $pluginFile)
    {
    }

    /**
     * Is this the Premium edition? Reads the VELOOM_EDITION constant; defaults to
     * Free (the safe assumption if the constant is somehow missing).
     */
    public static function isPremiumEdition(): bool
    {
        return defined('VELOOM_EDITION') && (string) constant('VELOOM_EDITION') === 'premium';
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
     * True when Freemius credentials are available (built-in by default).
     */
    public static function isConfigured(): bool
    {
        return self::productId() !== '' && self::publicKey() !== '';
    }

    /**
     * Whether the SDK actually booted this request.
     */
    public function isActive(): bool
    {
        return $this->fs !== null;
    }

    /**
     * Boot the Freemius SDK and register the veloom premium-gate bridge.
     *
     * Safe to call unconditionally on boot in either edition: it no-ops when the
     * SDK is not vendored or credentials are blank.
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

        if ($this->loadSdk() === null) {
            return;
        }

        $this->fs = $this->init();

        if ($this->fs === null) {
            return;
        }

        // Premium-gate bridge. Harmless in Free (Free routes are never gated);
        // in Premium it lets Freemius own the isPremiumActive() decision.
        add_filter('veloom/premium_is_active', function ($current) {
            $decision = $this->decideActive();

            return $decision === null ? $current : $decision;
        }, 10, 1);

        add_filter('veloom/premium_plan_names', function (array $plans): array {
            $slug = $this->planSlug();
            if ($slug !== '' && ! in_array($slug, $plans, true)) {
                $plans[] = $slug;
            }

            return $plans;
        }, 10, 1);
    }

    /**
     * Locate and load the vendored Freemius SDK entrypoint (`freemius/start.php`).
     * Returns a truthy marker when available, or null when the SDK is absent.
     */
    private function loadSdk(): ?string
    {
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
     * Initialise the Freemius SDK for the current edition.
     *
     * Free: `is_premium => false`, not premium-only, opt-in stays voluntary
     * (WordPress.org-compliant freemium funnel). Premium: full paid activation.
     *
     * @return mixed the SDK instance, or null on failure.
     */
    private function init(): mixed
    {
        if (! function_exists('fs_dynamic_init')) {
            return null;
        }

        $isPremium = self::isPremiumEdition();

        try {
            return fs_dynamic_init([
                'id'                  => self::productId(),
                'slug'                => self::SLUG,
                'type'                => 'plugin',
                'public_key'          => self::publicKey(),
                'is_premium'          => $isPremium,
                // Free build must NOT be premium-only, and must expose that a
                // premium version exists so the upgrade funnel appears.
                'is_premium_only'     => $isPremium,
                'has_premium_version' => true,
                'has_addons'          => false,
                'has_paid_plans'      => true,
                'trial'               => [
                    'days'               => self::TRIAL_DAYS,
                    'is_require_payment' => false,
                ],
                // Nest Freemius' Account + Pricing pages under veloom's own
                // top-level admin menu (registered by SettingsPage via
                // add_menu_page with slug "veloom"), not under Settings.
                'menu'                => [
                    'slug'    => 'veloom',
                    'account' => true,
                    'contact' => false,
                    'support' => false,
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
     *                   built-in contract.
     */
    public function decideActive(): ?bool
    {
        if ($this->fs === null) {
            return null;
        }

        try {
            if (! is_object($this->fs)) {
                return null;
            }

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
            if (! is_object($this->fs) || ! method_exists($this->fs, 'get_plan')) {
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
