<?php

declare(strict_types=1);

namespace TypeBlock\Deployment\Providers;

/**
 * Contract for deployment platform adapters — Phase 22.
 *
 * Implement this interface to integrate any CI/CD or hosting platform.
 * Four built-in providers ship with TypeBlock Premium:
 *   - VercelDeploymentProvider
 *   - NetlifyDeploymentProvider
 *   - CloudflarePagesDeploymentProvider
 *   - GenericWebhookDeploymentProvider
 *
 * Register additional providers via the typeblock/deployment_providers filter.
 */
interface DeploymentProviderInterface
{
    /**
     * Machine-readable provider identifier (e.g. "vercel", "netlify").
     * Used as the key in the /deploy/targets response.
     */
    public function name(): string;

    /**
     * Human-readable label shown in the admin UI and API responses.
     */
    public function label(): string;

    /**
     * Whether this provider is fully configured and can accept deployments.
     */
    public function isConfigured(): bool;

    /**
     * Trigger a production or branch deployment.
     *
     * @param  array<string, mixed> $options  Provider-specific options:
     *                                         - 'branch'    string  target branch (optional)
     *                                         - 'post_type' string  originating post type (optional)
     *                                         - 'post_id'   int     originating post ID (optional)
     * @return array{triggered: bool, deploy_id: string|null, url: string|null, message: string}
     */
    public function trigger(array $options = []): array;

    /**
     * Trigger a preview / branch deploy for draft content.
     *
     * @param  array<string, mixed> $options  Same keys as trigger() plus:
     *                                         - 'preview_token' string  TypeBlock preview token
     * @return array{triggered: bool, deploy_id: string|null, preview_url: string|null, message: string}
     */
    public function triggerPreview(array $options = []): array;

    /**
     * Poll the status of the most recent (or a specific) deploy.
     *
     * @param  string|null $deployId  Deploy ID returned by trigger() or triggerPreview().
     *                                When null, returns the most recent deploy status.
     * @return array{state: string, url: string|null, created_at: string|null, duration_ms: int|null, deploy_id: string|null}
     *                                state values: queued | building | ready | error | cancelled | unknown
     */
    public function status(?string $deployId = null): array;
}
