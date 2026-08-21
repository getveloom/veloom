<?php

declare(strict_types=1);

namespace TypeBlock\Developer;

use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Webhooks\WebhookDispatcher;

/**
 * Webhook Simulator — Phase 24.
 *
 * Sends a test event payload to any registered webhook endpoint and returns
 * the full HTTP exchange (request headers, body, response status, latency).
 *
 * Invaluable during local development — no need to publish real content to
 * verify that your webhook handler receives correct payloads.
 */
final class WebhookSimulator
{
    /** Built-in test event payloads for common TypeBlock events. */
    private const TEST_PAYLOADS = [
        'content_published' => [
            'event'      => 'content_published',
            'post_id'    => 1,
            'post_type'  => 'post',
            'title'      => 'Test Post',
            'slug'       => 'test-post',
            'author_id'  => 1,
            'timestamp'  => null, // filled at send-time
        ],
        'content_updated' => [
            'event'      => 'content_updated',
            'post_id'    => 1,
            'post_type'  => 'post',
            'title'      => 'Test Post (Updated)',
            'slug'       => 'test-post',
            'timestamp'  => null,
        ],
        'content_deleted' => [
            'event'     => 'content_deleted',
            'post_id'   => 1,
            'post_type' => 'post',
            'slug'      => 'test-post',
            'timestamp' => null,
        ],
        'editorial_approved' => [
            'event'        => 'editorial_approved',
            'post_id'      => 1,
            'final_status' => 'publish',
            'timestamp'    => null,
        ],
        'editorial_rejected' => [
            'event'     => 'editorial_rejected',
            'post_id'   => 1,
            'reason'    => 'Needs revision',
            'timestamp' => null,
        ],
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly WebhookDispatcher $webhookDispatcher,
    ) {}

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Send a test webhook to a specific endpoint URL and return the full exchange.
     *
     * @param  string               $targetUrl    The endpoint URL to POST to.
     * @param  string               $event        Event name (e.g. 'content_published').
     * @param  string               $secret       HMAC secret for signing (empty = no signature).
     * @param  array<string, mixed> $customPayload Override the default test payload (optional).
     * @return array{
     *   target_url: string,
     *   event: string,
     *   request: array{method: string, headers: array<string, string>, body: string},
     *   response: array{status_code: int, body: string, headers: array<string, string>},
     *   duration_ms: int,
     *   success: bool
     * }
     */
    public function simulate(
        string $targetUrl,
        string $event = 'content_published',
        string $secret = '',
        array $customPayload = []
    ): array {
        $payload = $this->buildPayload($event, $customPayload);
        $body    = (string) json_encode($payload);

        $requestHeaders = [
            'Content-Type'          => 'application/json',
            'User-Agent'            => 'TypeBlock-Simulator/' . (defined('TYPEBLOCK_VERSION') ? TYPEBLOCK_VERSION : '1.5.0'),
            'X-TypeBlock-Event'     => $event,
            'X-TypeBlock-Simulated' => '1',
            'X-TypeBlock-Delivery'  => bin2hex(random_bytes(8)),
        ];

        if ($secret !== '') {
            $requestHeaders['X-TypeBlock-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        $startMs  = (int) round(microtime(true) * 1000);
        $response = wp_remote_post($targetUrl, [
            'timeout'    => 15,
            'headers'    => $requestHeaders,
            'body'       => $body,
            'user-agent' => $requestHeaders['User-Agent'],
        ]);
        $durationMs = (int) round(microtime(true) * 1000) - $startMs;

        if (is_wp_error($response)) {
            return [
                'target_url' => $targetUrl,
                'event'      => $event,
                'request'    => [
                    'method'  => 'POST',
                    'headers' => $requestHeaders,
                    'body'    => $body,
                ],
                'response'   => [
                    'status_code' => 0,
                    'body'        => $response->get_error_message(),
                    'headers'     => [],
                ],
                'duration_ms' => $durationMs,
                'success'     => false,
            ];
        }

        $statusCode      = (int) wp_remote_retrieve_response_code($response);
        $responseBody    = (string) wp_remote_retrieve_body($response);
        $responseHeaders = [];

        foreach (wp_remote_retrieve_headers($response) as $key => $value) {
            $responseHeaders[$key] = is_array($value) ? implode(', ', $value) : (string) $value;
        }

        return [
            'target_url' => $targetUrl,
            'event'      => $event,
            'request'    => [
                'method'  => 'POST',
                'headers' => $requestHeaders,
                'body'    => $body,
            ],
            'response'   => [
                'status_code' => $statusCode,
                'body'        => mb_substr($responseBody, 0, 4096), // cap at 4 KB
                'headers'     => $responseHeaders,
            ],
            'duration_ms' => $durationMs,
            'success'     => $statusCode >= 200 && $statusCode < 300,
        ];
    }

    /**
     * Returns the list of available built-in test event names.
     *
     * @return string[]
     */
    public function availableEvents(): array
    {
        return array_keys(self::TEST_PAYLOADS);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function buildPayload(string $event, array $override = []): array
    {
        $base = self::TEST_PAYLOADS[$event] ?? [
            'event'     => $event,
            'timestamp' => null,
        ];

        $base['timestamp'] = gmdate('c');
        $base['source']    = home_url();

        return array_merge($base, $override);
    }
}
