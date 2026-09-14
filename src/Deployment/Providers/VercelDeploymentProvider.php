<?php

declare(strict_types=1);

namespace Veloom\Deployment\Providers;

use Veloom\Settings\SettingsRepository;
use Veloom\Support\UrlSafetyGuard;

/**
 * Vercel deployment provider.
 *
 * Triggers deployments via Vercel Deploy Hooks and optionally polls
 * deployment status via the Vercel REST API.
 *
 * Settings keys:
 *   deploy_vercel_hook_url   string  Deploy hook URL from Vercel project settings
 *   deploy_vercel_api_token  string  Vercel API token (optional, for status polling)
 *   deploy_vercel_team_id    string  Team ID (optional, for team projects)
 */
final class VercelDeploymentProvider implements DeploymentProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    public function name(): string
    {
        return 'vercel';
    }

    public function label(): string
    {
        return 'Vercel';
    }

    public function isConfigured(): bool
    {
        return $this->hookUrl() !== '';
    }

    public function trigger(array $options = []): array
    {
        $hookUrl = $this->hookUrl();

        if ($hookUrl === '') {
            return $this->errorResult('Vercel deploy hook URL is not configured.');
        }

        // SSRF guard
        if (! UrlSafetyGuard::isSafeUrl($hookUrl)) {
            return $this->errorResult('Blocked: hook URL resolves to a private or reserved address.');
        }

        $response = wp_remote_post($hookUrl, [
            'timeout'    => 10,
            'user-agent' => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.1'),
        ]);

        if (is_wp_error($response)) {
            return $this->errorResult($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if ($code !== 200 && $code !== 201) {
            return $this->errorResult("Vercel returned HTTP {$code}.");
        }

        return [
            'triggered' => true,
            'deploy_id' => $body['job']['id'] ?? null,
            'url'        => null,
            'message'   => 'Deployment triggered successfully.',
        ];
    }

    public function triggerPreview(array $options = []): array
    {
        // Vercel preview deploys are branch-based; trigger via the same hook
        // but append ?gitBranch= when a branch is specified.
        $hookUrl = $this->hookUrl();
        $branch  = (string) ($options['branch'] ?? '');

        if ($hookUrl === '') {
            return ['triggered' => false, 'deploy_id' => null, 'preview_url' => null, 'message' => 'Hook URL not configured.'];
        }

        if ($branch !== '') {
            $hookUrl = add_query_arg('gitBranch', rawurlencode($branch), $hookUrl);
        }

        $response = wp_remote_post($hookUrl, [
            'timeout'    => 10,
            'user-agent' => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.1'),
        ]);

        if (is_wp_error($response)) {
            return ['triggered' => false, 'deploy_id' => null, 'preview_url' => null, 'message' => $response->get_error_message()];
        }

        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        return [
            'triggered'   => true,
            'deploy_id'   => $body['job']['id'] ?? null,
            'preview_url' => null, // Vercel provides the URL asynchronously.
            'message'     => 'Preview deployment triggered.',
        ];
    }

    public function status(?string $deployId = null): array
    {
        $apiToken = (string) $this->settings->get('deploy_vercel_api_token', '');
        $teamId   = (string) $this->settings->get('deploy_vercel_team_id', '');

        if ($apiToken === '') {
            return $this->unknownStatus('Vercel API token not configured — cannot poll status.');
        }

        // BUG-4 FIX: Validate $deployId before interpolating it into the URL.
        // Vercel deployment IDs are alphanumeric identifiers (e.g. "dpl_abc123").
        // Reject anything containing path separators or query characters to
        // prevent path-traversal and query-parameter injection.
        if ($deployId !== null && ! preg_match('/^[a-zA-Z0-9_-]+$/', $deployId)) {
            return $this->unknownStatus('Invalid deploy ID format.');
        }

        $url = $deployId !== null
            ? 'https://api.vercel.com/v13/deployments/' . rawurlencode($deployId)
            : 'https://api.vercel.com/v6/deployments?limit=1';

        if ($teamId !== '') {
            $url = add_query_arg('teamId', $teamId, $url);
        }

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'headers' => ['Authorization' => "Bearer {$apiToken}"],
        ]);

        if (is_wp_error($response)) {
            return $this->unknownStatus($response->get_error_message());
        }

        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        // When listing, grab the first deployment.
        $deploy = $deployId !== null ? $body : ($body['deployments'][0] ?? []);

        return [
            'state'       => $this->normaliseVercelState((string) ($deploy['readyState'] ?? 'UNKNOWN')),
            'url'         => isset($deploy['url']) ? 'https://' . $deploy['url'] : null,
            // BUG-5 FIX: gmdate() instead of date() to always emit UTC ISO 8601.
            'created_at'  => isset($deploy['createdAt']) ? gmdate('c', (int) ($deploy['createdAt'] / 1000)) : null,
            'duration_ms' => isset($deploy['buildingAt'], $deploy['ready'])
                ? (int) ($deploy['ready'] - $deploy['buildingAt'])
                : null,
            'deploy_id'   => $deploy['uid'] ?? $deploy['id'] ?? null,
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function hookUrl(): string
    {
        return (string) $this->settings->get('deploy_vercel_hook_url', '');
    }

    private function normaliseVercelState(string $state): string
    {
        return match (strtoupper($state)) {
            'QUEUED', 'INITIALIZING'        => 'queued',
            'BUILDING', 'DEPLOYING'         => 'building',
            'READY'                         => 'ready',
            'ERROR', 'BUILD_ERROR'          => 'error',
            'CANCELED', 'CANCELLED'         => 'cancelled',
            default                         => 'unknown',
        };
    }

    /** @return array{triggered: bool, deploy_id: null, url: null, message: string} */
    private function errorResult(string $message): array
    {
        return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => $message];
    }

    /** @return array{state: string, url: null, created_at: null, duration_ms: null, deploy_id: null} */
    private function unknownStatus(string $reason = ''): array
    {
        return ['state' => 'unknown', 'url' => null, 'created_at' => null, 'duration_ms' => null, 'deploy_id' => null];
    }
}
