<?php

declare(strict_types=1);

namespace Veloom\Deployment\Providers;

use Veloom\Settings\SettingsRepository;
use Veloom\Support\UrlSafetyGuard;

/**
 * Netlify deployment provider.
 *
 * Triggers builds via Netlify Build Hooks and polls status via the
 * Netlify REST API.
 *
 * Settings keys:
 *   deploy_netlify_hook_url   string  Build hook URL from Netlify site settings
 *   deploy_netlify_api_token  string  Netlify personal access token (for status polling)
 *   deploy_netlify_site_id    string  Netlify site ID (for status polling)
 */
final class NetlifyDeploymentProvider implements DeploymentProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    public function name(): string
    {
        return 'netlify';
    }

    public function label(): string
    {
        return 'Netlify';
    }

    public function isConfigured(): bool
    {
        return $this->hookUrl() !== '';
    }

    public function trigger(array $options = []): array
    {
        return $this->post($this->hookUrl(), 'Deployment triggered successfully.');
    }

    public function triggerPreview(array $options = []): array
    {
        $result = $this->post($this->hookUrl(), 'Preview deployment triggered.');
        return [
            'triggered'   => $result['triggered'],
            'deploy_id'   => $result['deploy_id'],
            'preview_url' => null, // Netlify returns the URL asynchronously via the API.
            'message'     => $result['message'],
        ];
    }

    public function status(?string $deployId = null): array
    {
        $apiToken = (string) $this->settings->get('deploy_netlify_api_token', '');
        $siteId   = (string) $this->settings->get('deploy_netlify_site_id', '');

        if ($apiToken === '' || $siteId === '') {
            return $this->unknownStatus();
        }

        // BUG-4 FIX: Validate $deployId before interpolating it into the URL.
        // Netlify deploy IDs are alphanumeric hex strings. Reject anything that
        // does not match to prevent path-traversal / query-parameter injection.
        if ($deployId !== null && ! preg_match('/^[a-zA-Z0-9_-]+$/', $deployId)) {
            return $this->unknownStatus();
        }

        $url = $deployId !== null
            ? 'https://api.netlify.com/api/v1/deploys/' . rawurlencode($deployId)
            : "https://api.netlify.com/api/v1/sites/{$siteId}/deploys?per_page=1";

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'headers' => ['Authorization' => "Bearer {$apiToken}"],
        ]);

        if (is_wp_error($response)) {
            return $this->unknownStatus();
        }

        $body   = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        $deploy = $deployId !== null ? $body : ($body[0] ?? []);

        $createdAt   = isset($deploy['created_at']) ? strtotime((string) $deploy['created_at']) : null;
        $publishedAt = isset($deploy['published_at']) ? strtotime((string) $deploy['published_at']) : null;
        $durationMs  = ($createdAt && $publishedAt && $publishedAt > $createdAt)
            ? ($publishedAt - $createdAt) * 1000
            : null;

        return [
            'state'       => $this->normaliseNetlifyState((string) ($deploy['state'] ?? 'unknown')),
            'url'         => $deploy['deploy_ssl_url'] ?? $deploy['url'] ?? null,
            // BUG-5 FIX: gmdate() instead of date() to always emit UTC ISO 8601.
            'created_at'  => $createdAt ? gmdate('c', $createdAt) : null,
            'duration_ms' => $durationMs,
            'deploy_id'   => $deploy['id'] ?? null,
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function hookUrl(): string
    {
        return (string) $this->settings->get('deploy_netlify_hook_url', '');
    }

    /** @return array{triggered: bool, deploy_id: string|null, url: null, message: string} */
    private function post(string $hookUrl, string $successMessage): array
    {
        if ($hookUrl === '') {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => 'Netlify build hook URL not configured.'];
        }

        // SSRF guard
        if (! UrlSafetyGuard::isSafeUrl($hookUrl)) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => 'Blocked: hook URL resolves to a private or reserved address.'];
        }

        $response = wp_remote_post($hookUrl, [
            'timeout'    => 10,
            'user-agent' => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.2'),
        ]);

        if (is_wp_error($response)) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if ($code !== 200 && $code !== 201) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => "Netlify returned HTTP {$code}."];
        }

        return ['triggered' => true, 'deploy_id' => $body['id'] ?? null, 'url' => null, 'message' => $successMessage];
    }

    private function normaliseNetlifyState(string $state): string
    {
        return match ($state) {
            'enqueued', 'building', 'uploading', 'processing' => 'building',
            'ready'                                            => 'ready',
            'error'                                            => 'error',
            'cancelled'                                        => 'cancelled',
            default                                            => 'unknown',
        };
    }

    /** @return array{state: string, url: null, created_at: null, duration_ms: null, deploy_id: null} */
    private function unknownStatus(): array
    {
        return ['state' => 'unknown', 'url' => null, 'created_at' => null, 'duration_ms' => null, 'deploy_id' => null];
    }
}
