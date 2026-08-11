<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

final class SettingsController extends BaseController
{
    protected $namespace = 'typeblock/v1';

    protected $rest_base = 'settings';

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getSettings'],
                    'permission_callback' => $this->authenticator?->maybeRequire('settings') ?? '__return_true',
                ],
                [
                    'methods' => 'PUT',
                    'callback' => [$this, 'updateSettings'],
                    'permission_callback' => $this->authenticator?->maybeRequire('settings') ?? '__return_true',
                ],
            ]
        );
    }

    public function getSettings(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond($this->settings->all());
    }

    public function updateSettings(WP_REST_Request $request): WP_REST_Response
    {
        $body = $request->get_json_params();
        $payload = is_array($body) ? $body : [];
        $updated = $this->settings->sanitize($payload);

        update_option(SettingsRepository::OPTION_NAME, $updated, false);
        // Flush in-memory cache so the next settings->all() / settings->get()
        // call within this request returns the freshly written data.
        $this->settings->invalidate();
        $this->cache->invalidateTags(['openapi:collection', 'sdk:collection', 'routes:collection']);

        return $this->respond($this->settings->all());
    }
}
