<?php

declare(strict_types=1);

namespace Veloom\Syndication;

use Veloom\Settings\SettingsRepository;
use Veloom\Support\UrlSafetyGuard;
use WP_Post;

/**
 * Syndication Pusher — Phase 23.
 *
 * Pushes a single post to one or more configured downstream veloom
 * instances via signed HTTP. Uses the same HMAC-SHA256 signature
 * scheme as the webhook platform.
 *
 * Settings keys:
 *   syndication_targets  array  [{url, token, secret, post_types[]}]
 */
final class SyndicationPusher
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SyndicationLog $log,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Push a post to all configured downstream instances that accept its post type.
     *
     * @param  WP_Post              $post     The post to push.
     * @param  array<string, mixed> $options  Optional: 'full' bool (include block content), 'partial' array (field subset)
     * @return array<int, array{target: string, success: bool, status_code: int, message: string}>
     */
    public function push(WP_Post $post, array $options = []): array
    {
        $targets = $this->settings->get('syndication_targets', []);
        $results = [];

        if (! is_array($targets) || empty($targets)) {
            return $results;
        }

        $payload = $this->buildPayload($post, $options);

        foreach ($targets as $target) {
            $url      = (string) ($target['url']    ?? '');
            $token    = (string) ($target['token']  ?? '');
            $secret   = (string) ($target['secret'] ?? '');
            $accepted = (array)  ($target['post_types'] ?? []);

            if ($url === '') {
                continue;
            }

            if (! empty($accepted) && ! in_array($post->post_type, $accepted, true)) {
                continue;
            }

            $result    = $this->sendToTarget($url, $token, $secret, $payload);
            $results[] = array_merge(['target' => $url], $result);

            $this->log->record([
                'post_id'     => $post->ID,
                'target_url'  => $url,
                'status_code' => $result['status_code'],
                'success'     => $result['success'],
                'message'     => $result['message'],
            ]);
        }

        return $results;
    }

    /**
     * Push a single post to a specific target URL.
     *
     * @return array{target: string, success: bool, status_code: int, message: string}
     */
    public function pushToTarget(WP_Post $post, string $targetUrl, string $token = '', string $secret = '', array $options = []): array
    {
        $payload = $this->buildPayload($post, $options);
        $result  = $this->sendToTarget($targetUrl, $token, $secret, $payload);

        $this->log->record([
            'post_id'     => $post->ID,
            'target_url'  => $targetUrl,
            'status_code' => $result['status_code'],
            'success'     => $result['success'],
            'message'     => $result['message'],
        ]);

        return array_merge(['target' => $targetUrl], $result);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Build the syndication payload from a post.
     *
     * Applies the veloom/syndication_transform filter before returning.
     *
     * @param  array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function buildPayload(WP_Post $post, array $options = []): array
    {
        $payload = [
            'source_instance' => home_url(),
            'source_id'       => $post->ID,
            'post_type'       => $post->post_type,
            'slug'            => $post->post_name,
            'title'           => $post->post_title,
            'excerpt'         => $post->post_excerpt,
            'status'          => $post->post_status,
            'modified_gmt'    => $post->post_modified_gmt,
            'canonical_url'   => get_permalink($post->ID) ?: home_url('/' . $post->post_name),
        ];

        // Include full content when requested.
        if (! empty($options['full'])) {
            $payload['content'] = $post->post_content;
        }

        // Apply partial field filter when specified.
        if (! empty($options['partial']) && is_array($options['partial'])) {
            $payload = array_intersect_key($payload, array_flip($options['partial']));
        }

        /**
         * Allows per-instance payload mutation before push.
         *
         * @param array<string, mixed> $payload     The payload to send.
         * @param WP_Post              $post        The post being pushed.
         * @param array<string, mixed> $options     Push options.
         */
        return (array) apply_filters('veloom/syndication_transform', $payload, $post, $options);
    }

    /**
     * @return array{success: bool, status_code: int, message: string}
     */
    private function sendToTarget(string $url, string $token, string $secret, array $payload): array
    {
        // SSRF guard: block private/loopback/link-local targets.
        if (! UrlSafetyGuard::isSafeUrl($url)) {
            return ['success' => false, 'status_code' => 0, 'message' => 'Blocked: target URL resolves to a private or reserved address.'];
        }

        $endpoint = trailingslashit($url) . 'wp-json/veloom/v1/syndication/receive';
        $body     = (string) json_encode($payload);

        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent'   => 'veloom/' . (defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.1'),
        ];

        if ($token !== '') {
            $headers['Authorization'] = "Bearer {$token}";
        }

        if ($secret !== '') {
            $headers['X-veloom-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        $startMs  = (int) round(microtime(true) * 1000);
        $response = wp_remote_post($endpoint, [
            'timeout' => 15,
            'headers' => $headers,
            'body'    => $body,
        ]);
        $durationMs = (int) round(microtime(true) * 1000) - $startMs;

        if (is_wp_error($response)) {
            return ['success' => false, 'status_code' => 0, 'message' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);

        return [
            'success'     => $code >= 200 && $code < 300,
            'status_code' => (int) $code,
            'message'     => $code >= 200 && $code < 300
                ? "Pushed successfully ({$code}) in {$durationMs} ms."
                : "Push failed with HTTP {$code}.",
        ];
    }
}
