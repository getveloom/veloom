<?php

declare(strict_types=1);

namespace Veloom\Deployment\Providers;

use Veloom\Settings\SettingsRepository;
use Veloom\Support\UrlSafetyGuard;

/**
 * Cloudflare Pages deployment provider.
 *
 * Triggers deployments via the Cloudflare Pages API and polls status
 * via the same API.
 *
 * Settings keys:
 *   deploy_cf_api_token    string  Cloudflare API token with Pages:Edit permission
 *   deploy_cf_account_id   string  Cloudflare account ID
 *   deploy_cf_project_name string  Cloudflare Pages project name
 */
final class CloudflarePagesDeploymentProvider implements DeploymentProviderInterface
{
    private const BASE_URL = 'https://api.cloudflare.com/client/v4';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    public function name(): string
    {
        return 'cloudflare-pages';
    }

    public function label(): string
    {
        return 'Cloudflare Pages';
    }

    public function isConfigured(): bool
    {
        return $this->apiToken() !== ''
            && $this->accountId() !== ''
            && $this->projectName() !== '';
    }

    public function trigger(array $options = []): array
    {
        return $this->createDeployment($options['branch'] ?? null);
    }

    public function triggerPreview(array $options = []): array
    {
        $branch = (string) ($options['branch'] ?? 'preview');
        $result = $this->createDeployment($branch);

        return [
            'triggered'   => $result['triggered'],
            'deploy_id'   => $result['deploy_id'],
            'preview_url' => $result['url'],
            'message'     => $result['message'],
        ];
    }

    public function status(?string $deployId = null): array
    {
        if (! $this->isConfigured()) {
            return $this->unknownStatus();
        }

        // BUG-4 FIX: Validate $deployId before interpolating it into the URL.
        // Cloudflare Pages deployment IDs are alphanumeric hex strings. Reject
        // anything that does not match to prevent path-traversal / query-parameter
        // injection (same pattern applied to Netlify and Vercel providers).
        if ($deployId !== null && ! preg_match('/^[a-zA-Z0-9_-]+$/', $deployId)) {
            return $this->unknownStatus();
        }

        $accountId   = $this->accountId();
        $projectName = $this->projectName();

        $url = $deployId !== null
            ? self::BASE_URL . '/accounts/' . rawurlencode($accountId)
                . '/pages/projects/' . rawurlencode($projectName)
                . '/deployments/' . rawurlencode($deployId)
            : self::BASE_URL . '/accounts/' . rawurlencode($accountId)
                . '/pages/projects/' . rawurlencode($projectName)
                . '/deployments?per_page=1';

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiToken(),
                'Content-Type'  => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            return $this->unknownStatus();
        }

        $body   = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        $result = $body['result'] ?? [];
        $deploy = $deployId !== null ? $result : ($result[0] ?? []);

        $createdAt  = isset($deploy['created_on']) ? strtotime((string) $deploy['created_on']) : null;
        $completedAt = isset($deploy['latest_stage']['ended_on'])
            ? strtotime((string) $deploy['latest_stage']['ended_on'])
            : null;

        return [
            'state'       => $this->normaliseCfState((string) ($deploy['latest_stage']['status'] ?? 'unknown')),
            'url'         => $deploy['url'] ?? null,
            // BUG-5 FIX: gmdate() instead of date() to always emit UTC ISO 8601,
            // matching the behaviour of the Netlify and Vercel providers.
            'created_at'  => $createdAt ? gmdate('c', $createdAt) : null,
            'duration_ms' => ($createdAt && $completedAt && $completedAt > $createdAt)
                ? ($completedAt - $createdAt) * 1000
                : null,
            'deploy_id'   => $deploy['id'] ?? null,
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @return array{triggered: bool, deploy_id: string|null, url: string|null, message: string} */
    private function createDeployment(?string $branch): array
    {
        if (! $this->isConfigured()) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => 'Cloudflare Pages is not fully configured.'];
        }

        $accountId   = $this->accountId();
        $projectName = $this->projectName();
        $url         = self::BASE_URL . "/accounts/{$accountId}/pages/projects/{$projectName}/deployments";

        $body = $branch !== null ? (json_encode(['branch' => $branch]) ?: '{"branch":""}') : '{}';

        $response = wp_remote_post($url, [
            'timeout' => 10,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiToken(),
                'Content-Type'  => 'application/json',
            ],
            'body' => $body,
        ]);

        if (is_wp_error($response)) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => $response->get_error_message()];
        }

        $code        = wp_remote_retrieve_response_code($response);
        $responseBody = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        $result      = $responseBody['result'] ?? [];

        if ($code !== 200 && $code !== 201) {
            $errMsg = $responseBody['errors'][0]['message'] ?? "HTTP {$code}";
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => "Cloudflare Pages error: {$errMsg}"];
        }

        return [
            'triggered' => true,
            'deploy_id' => $result['id'] ?? null,
            'url'       => $result['url'] ?? null,
            'message'   => 'Deployment triggered successfully.',
        ];
    }

    private function apiToken(): string
    {
        return (string) $this->settings->get('deploy_cf_api_token', '');
    }

    private function accountId(): string
    {
        return (string) $this->settings->get('deploy_cf_account_id', '');
    }

    private function projectName(): string
    {
        return (string) $this->settings->get('deploy_cf_project_name', '');
    }

    private function normaliseCfState(string $state): string
    {
        return match ($state) {
            'queued'                      => 'queued',
            'active', 'running'           => 'building',
            'success'                     => 'ready',
            'failure', 'canceled'         => 'error',
            default                       => 'unknown',
        };
    }

    /** @return array{state: string, url: null, created_at: null, duration_ms: null, deploy_id: null} */
    private function unknownStatus(): array
    {
        return ['state' => 'unknown', 'url' => null, 'created_at' => null, 'duration_ms' => null, 'deploy_id' => null];
    }
}
