<?php

declare(strict_types=1);

namespace TypeBlock\Deployment\Providers;

use TypeBlock\Settings\SettingsRepository;

/**
 * Generic webhook deployment provider.
 *
 * Sends a simple HTTP POST to any URL — compatible with GitHub Actions
 * repository_dispatch, CircleCI, Jenkins, Render, AWS Amplify, and any
 * CI/CD system that accepts an inbound webhook.
 *
 * Settings keys:
 *   deploy_generic_hook_url    string  Target URL to POST to
 *   deploy_generic_hook_secret string  Optional: added as X-TypeBlock-Signature header (HMAC-SHA256)
 *   deploy_generic_hook_method string  HTTP method (POST or GET, default: POST)
 */
final class GenericWebhookDeploymentProvider implements DeploymentProviderInterface
{
    public function __construct(
        private readonly SettingsRepository $settings,
    ) {}

    public function name(): string
    {
        return 'generic-webhook';
    }

    public function label(): string
    {
        return 'Generic Webhook';
    }

    public function isConfigured(): bool
    {
        return $this->hookUrl() !== '';
    }

    public function trigger(array $options = []): array
    {
        return $this->send($options);
    }

    public function triggerPreview(array $options = []): array
    {
        $result = $this->send(array_merge($options, ['preview' => true]));
        return [
            'triggered'   => $result['triggered'],
            'deploy_id'   => $result['deploy_id'],
            'preview_url' => null,
            'message'     => $result['message'],
        ];
    }

    /**
     * Generic webhook providers do not have a status API —
     * always returns 'unknown'.
     */
    public function status(?string $deployId = null): array
    {
        return ['state' => 'unknown', 'url' => null, 'created_at' => null, 'duration_ms' => null, 'deploy_id' => null];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /** @return array{triggered: bool, deploy_id: null, url: null, message: string} */
    private function send(array $options): array
    {
        $hookUrl = $this->hookUrl();

        if ($hookUrl === '') {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => 'Generic webhook URL not configured.'];
        }

        $payload = json_encode(array_merge([
            'source'    => 'typeblock',
            'event'     => 'content_published',
            'timestamp' => gmdate('c'),
        ], $options)) ?: '{}';

        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent'   => 'TypeBlock/' . (defined('TYPEBLOCK_VERSION') ? TYPEBLOCK_VERSION : '1.3.0'),
        ];

        $secret = (string) $this->settings->get('deploy_generic_hook_secret', '');
        if ($secret !== '') {
            $headers['X-TypeBlock-Signature'] = 'sha256=' . hash_hmac('sha256', $payload, $secret);
        }

        $method = strtoupper((string) $this->settings->get('deploy_generic_hook_method', 'POST'));

        $args = ['timeout' => 10, 'headers' => $headers, 'body' => $payload];

        $response = $method === 'GET'
            ? wp_remote_get(add_query_arg(['typeblock_event' => 'deploy'], $hookUrl), $args)
            : wp_remote_post($hookUrl, $args);

        if (is_wp_error($response)) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);

        if ($code < 200 || $code >= 300) {
            return ['triggered' => false, 'deploy_id' => null, 'url' => null, 'message' => "Webhook returned HTTP {$code}."];
        }

        return ['triggered' => true, 'deploy_id' => null, 'url' => null, 'message' => 'Webhook dispatched successfully.'];
    }

    private function hookUrl(): string
    {
        return (string) $this->settings->get('deploy_generic_hook_url', '');
    }
}
