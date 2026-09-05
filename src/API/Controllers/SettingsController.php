<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

final class SettingsController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'settings';

    /**
     * Settings keys that contain secrets and must never be returned over the API.
     * These values can only be read/written through WP Admin (wp-options level).
     */
    private const SECRET_KEYS = [
        'cdn_api_key',
        'deploy_vercel_api_token',
        'deploy_netlify_api_token',
        'deploy_cf_api_token',
        'deploy_generic_hook_secret',
        'webhook_secret',
        'webhook_previous_secret',
        'audit_log_secret',
        'jwt_secret',
        'redis_password',
    ];

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods'             => 'GET',
                    'callback'            => [$this, 'getSettings'],
                    // Hard floor: WP admin capability required regardless of token auth state.
                    // The token-based auth layer is a second layer on top, not a replacement.
                    'permission_callback' => [$this, 'requireManageOptions'],
                ],
                [
                    'methods'             => 'PUT',
                    'callback'            => [$this, 'updateSettings'],
                    'permission_callback' => [$this, 'requireManageOptions'],
                ],
            ]
        );
    }

    /**
     * Hard-floor permission check: requires manage_options regardless of
     * token authentication state. Settings contain secrets (CDN tokens,
     * deploy webhooks, JWT signing key) and must only be accessible to
     * WordPress administrators.
     */
    public function requireManageOptions(): bool|WP_Error
    {
        if (! current_user_can('manage_options')) {
            return new WP_Error(
                'veloom_forbidden',
                __('You do not have permission to manage veloom settings.', 'veloom'),
                ['status' => 403]
            );
        }

        return true;
    }

    /**
     * GET /veloom/v1/settings
     *
     * Returns all settings with secrets redacted. Secret fields are never
     * transmitted over the API — they must be set through WP Admin only.
     */
    public function getSettings(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond($this->redactSecrets($this->settings->all()));
    }

    /**
     * PUT /veloom/v1/settings
     *
     * Updates settings. Incoming secret fields are ignored — secrets can only
     * be changed through the WP Admin settings form which has its own nonce.
     */
    public function updateSettings(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params();
        $payload = is_array($body) ? $body : [];

        // Strip secret keys from the API payload — they cannot be overwritten
        // via this endpoint. Changes to secrets go through WP Admin only.
        foreach (self::SECRET_KEYS as $key) {
            unset($payload[$key]);
        }

        $updated = $this->settings->sanitize($payload);

        // Preserve existing secrets from the current stored value so the
        // sanitize() merge does not accidentally clear them.
        $current = $this->settings->all();
        foreach (self::SECRET_KEYS as $key) {
            if (isset($current[$key])) {
                $updated[$key] = $current[$key];
            }
        }

        update_option(SettingsRepository::OPTION_NAME, $updated, false);
        // Flush in-memory cache so the next settings->all() / settings->get()
        // call within this request returns the freshly written data.
        $this->settings->invalidate();
        $this->cache->invalidateTags(['openapi:collection', 'sdk:collection', 'routes:collection']);

        return $this->respond($this->redactSecrets($this->settings->all()));
    }

    /**
     * Returns a copy of the settings array with all secret fields replaced
     * by a redaction sentinel so callers know the field exists but cannot
     * read the value.
     *
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function redactSecrets(array $settings): array
    {
        foreach (self::SECRET_KEYS as $key) {
            if (isset($settings[$key]) && $settings[$key] !== '') {
                $settings[$key] = '••••••••';
            }
        }

        return $settings;
    }
}
