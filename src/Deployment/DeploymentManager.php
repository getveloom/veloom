<?php

declare(strict_types=1);

namespace TypeBlock\Deployment;

use TypeBlock\Deployment\Providers\DeploymentProviderInterface;
use TypeBlock\Settings\SettingsRepository;
use WP_Post;

/**
 * Deployment Manager — Phase 22.
 *
 * Orchestrates deployments across all configured providers.
 * Used by DeploymentController and the WP-CLI deploy command.
 *
 * Responsibilities:
 *  - Maintain the list of registered providers (filter-extensible)
 *  - Route trigger / preview / status calls to the correct provider
 *  - Delegate condition evaluation to DeploymentConditionEvaluator
 *  - Emit the typeblock/deployment_triggered action after successful triggers
 */
final class DeploymentManager
{
    /** @var array<string, DeploymentProviderInterface> */
    private array $providers = [];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly DeploymentConditionEvaluator $evaluator,
        DeploymentProviderInterface ...$builtInProviders,
    ) {
        foreach ($builtInProviders as $provider) {
            $this->providers[$provider->name()] = $provider;
        }

        // Allow third-party plugins to register additional providers.
        $extra = (array) apply_filters('typeblock/deployment_providers', []);
        foreach ($extra as $provider) {
            if ($provider instanceof DeploymentProviderInterface) {
                $this->providers[$provider->name()] = $provider;
            }
        }
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Returns all configured deployment targets.
     *
     * @return array<int, array{name: string, label: string, configured: bool}>
     */
    public function targets(): array
    {
        $targets = [];
        foreach ($this->providers as $provider) {
            $targets[] = [
                'name'       => $provider->name(),
                'label'      => $provider->label(),
                'configured' => $provider->isConfigured(),
            ];
        }
        return $targets;
    }

    /**
     * Trigger a production deployment on the given provider (or the default).
     *
     * @param  string               $providerName  Provider name, or 'all' to fire all configured providers.
     * @param  array<string, mixed> $options       Passed through to the provider.
     * @param  WP_Post|null         $post          The post that initiated the deploy (for condition evaluation).
     * @return array<string, mixed>
     */
    public function trigger(string $providerName = 'all', array $options = [], ?WP_Post $post = null): array
    {
        $condition = $this->evaluator->evaluate($post, array_merge($options, ['provider' => $providerName]));

        if (! $condition['should_deploy']) {
            return [
                'triggered' => false,
                'reason'    => $condition['reason'],
                'results'   => [],
            ];
        }

        $results = [];

        foreach ($this->resolveProviders($providerName) as $provider) {
            if (! $provider->isConfigured()) {
                $results[$provider->name()] = [
                    'triggered' => false,
                    'message'   => 'Provider not configured.',
                ];
                continue;
            }

            $result = $provider->trigger($options);
            $results[$provider->name()] = $result;

            if ($result['triggered']) {
                /**
                 * Fires after a deployment is successfully triggered.
                 *
                 * @param string               $providerName  Provider name.
                 * @param array<string, mixed> $result        Trigger result.
                 * @param WP_Post|null         $post          Originating post.
                 */
                do_action('typeblock/deployment_triggered', $provider->name(), $result, $post);
            }
        }

        return [
            'triggered' => ! empty(array_filter($results, fn ($r) => $r['triggered'])),
            'reason'    => 'conditions_met',
            'results'   => $results,
        ];
    }

    /**
     * Trigger a preview deployment on the given provider.
     *
     * @param  string               $providerName
     * @param  array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function triggerPreview(string $providerName, array $options = []): array
    {
        $provider = $this->providers[$providerName] ?? null;

        if ($provider === null) {
            return ['triggered' => false, 'deploy_id' => null, 'preview_url' => null, 'message' => "Unknown provider '{$providerName}'."];
        }

        if (! $provider->isConfigured()) {
            return ['triggered' => false, 'deploy_id' => null, 'preview_url' => null, 'message' => 'Provider not configured.'];
        }

        return $provider->triggerPreview($options);
    }

    /**
     * Get the deploy status from the given provider.
     *
     * @return array<string, mixed>
     */
    public function status(string $providerName, ?string $deployId = null): array
    {
        $provider = $this->providers[$providerName] ?? null;

        if ($provider === null) {
            return ['state' => 'unknown', 'url' => null, 'created_at' => null, 'duration_ms' => null, 'deploy_id' => null, 'error' => "Unknown provider '{$providerName}'."];
        }

        return $provider->status($deployId);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, DeploymentProviderInterface>
     */
    private function resolveProviders(string $name): array
    {
        if ($name === 'all') {
            return $this->providers;
        }

        $provider = $this->providers[$name] ?? null;
        return $provider !== null ? [$name => $provider] : [];
    }
}
