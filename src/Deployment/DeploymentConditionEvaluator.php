<?php

declare(strict_types=1);

namespace TypeBlock\Deployment;

use TypeBlock\Settings\SettingsRepository;
use WP_Post;

/**
 * Deployment Condition Evaluator — Phase 22.
 *
 * Decides whether a content change should trigger a deployment based on
 * configurable rules. Prevents unnecessary builds and respects debounce
 * windows and maintenance schedules.
 *
 * Rules evaluated in order:
 *  1. Maintenance window — never deploy during a configured time range.
 *  2. Status filter — skip when only draft posts changed (configurable).
 *  3. Post-type allowlist — only deploy for specific post types.
 *  4. Debounce — suppress duplicate deploys within a configurable window.
 */
final class DeploymentConditionEvaluator
{
    /** Transient key prefix for debounce tracking. */
    private const DEBOUNCE_KEY = 'typeblock_deploy_debounce_';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Evaluate whether a deployment should be triggered for the given post.
     *
     * @param  WP_Post|null         $post     The post that triggered the event (null = manual trigger).
     * @param  array<string, mixed> $options  Override options:
     *                                         - 'force'      bool    bypass all conditions
     *                                         - 'provider'   string  provider name for per-provider debounce
     * @return array{should_deploy: bool, reason: string}
     */
    public function evaluate(?WP_Post $post = null, array $options = []): array
    {
        if (! empty($options['force'])) {
            return ['should_deploy' => true, 'reason' => 'forced'];
        }

        // 1. Maintenance window check.
        if ($this->inMaintenanceWindow()) {
            return ['should_deploy' => false, 'reason' => 'maintenance_window'];
        }

        // 2. Post status filter — skip draft-only changes.
        if ($post !== null && $this->isDraftOnlyChange($post)) {
            return ['should_deploy' => false, 'reason' => 'draft_only_change'];
        }

        // 3. Post-type allowlist.
        if ($post !== null && ! $this->isAllowedPostType($post->post_type)) {
            return ['should_deploy' => false, 'reason' => 'post_type_not_in_allowlist'];
        }

        // 4. Debounce window.
        $provider = (string) ($options['provider'] ?? 'default');
        if ($this->isDebounced($provider)) {
            return ['should_deploy' => false, 'reason' => 'debounce_window'];
        }

        // Record this deployment attempt for future debounce checks.
        $this->recordDeployAttempt($provider);

        return ['should_deploy' => true, 'reason' => 'conditions_met'];
    }

    /**
     * Check whether we are inside a configured maintenance window.
     * Window is defined in settings as 'deploy_maintenance_window':
     *   ['start' => '02:00', 'end' => '04:00', 'timezone' => 'UTC']
     */
    public function inMaintenanceWindow(): bool
    {
        $window = $this->settings->get('deploy_maintenance_window', []);

        if (! is_array($window) || empty($window['start']) || empty($window['end'])) {
            return false;
        }

        $tz    = $window['timezone'] ?? 'UTC';
        $now   = new \DateTimeImmutable('now', new \DateTimeZone($tz));
        $start = \DateTimeImmutable::createFromFormat('H:i', (string) $window['start'], new \DateTimeZone($tz));
        $end   = \DateTimeImmutable::createFromFormat('H:i', (string) $window['end'],   new \DateTimeZone($tz));

        if (! $start || ! $end) {
            return false;
        }

        $nowTs   = (int) $now->format('Hi');
        $startTs = (int) $start->format('Hi');
        $endTs   = (int) $end->format('Hi');

        // Handle windows that span midnight.
        if ($startTs <= $endTs) {
            return $nowTs >= $startTs && $nowTs < $endTs;
        }

        return $nowTs >= $startTs || $nowTs < $endTs;
    }

    /**
     * Reset the debounce lock for a provider (used in tests and manual triggers).
     */
    public function clearDebounce(string $provider = 'default'): void
    {
        delete_transient(self::DEBOUNCE_KEY . $provider);
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    private function isDraftOnlyChange(WP_Post $post): bool
    {
        $skipDrafts = (bool) $this->settings->get('deploy_skip_draft_changes', true);
        return $skipDrafts && in_array($post->post_status, ['draft', 'auto-draft', 'inherit'], true);
    }

    private function isAllowedPostType(string $postType): bool
    {
        $allowlist = $this->settings->get('deploy_post_type_allowlist', []);

        if (! is_array($allowlist) || empty($allowlist)) {
            return true; // No allowlist = all types allowed.
        }

        return in_array($postType, $allowlist, true);
    }

    private function isDebounced(string $provider): bool
    {
        return (bool) get_transient(self::DEBOUNCE_KEY . $provider);
    }

    private function recordDeployAttempt(string $provider): void
    {
        $windowSeconds = max(5, (int) $this->settings->get('deploy_debounce_seconds', 30));
        set_transient(self::DEBOUNCE_KEY . $provider, 1, $windowSeconds);
    }
}
