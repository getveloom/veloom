<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Deployment\DeploymentManager;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Deployment Controller — Phase 22.
 *
 * Exposes the DeploymentManager as a REST API, turning veloom into
 * the deployment control plane for headless WordPress projects.
 *
 * Endpoints:
 *   GET  /deploy/targets        — list all configured deployment targets
 *   POST /deploy/trigger        — trigger a production deployment
 *   GET  /deploy/status         — poll the latest deploy status
 *   POST /deploy/preview        — trigger a preview / branch deployment
 */
final class DeploymentController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly DeploymentManager $manager,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // GET /deploy/targets
        register_rest_route($base, '/deploy/targets', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'targets'],
            'permission_callback' => [$this, 'requireManageOptions'],
        ]]);

        // POST /deploy/trigger
        register_rest_route($base, '/deploy/trigger', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'trigger'],
            'permission_callback' => [$this, 'requireManageOptions'],
            'args'                => [
                'target' => [
                    'type'              => 'string',
                    'default'           => 'all',
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Provider name to trigger, or "all" for all configured providers.',
                ],
                'force' => [
                    'type'        => 'boolean',
                    'default'     => false,
                    'description' => 'Bypass debounce and condition checks.',
                ],
                'branch' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Optional branch name to deploy.',
                ],
            ],
        ]]);

        // GET /deploy/status
        register_rest_route($base, '/deploy/status', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'status'],
            'permission_callback' => [$this, 'requireManageOptions'],
            'args'                => [
                'target' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Provider name to poll status from.',
                ],
                'deploy_id' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Optional deploy ID. Omit to get the most recent deploy.',
                ],
            ],
        ]]);

        // POST /deploy/preview
        register_rest_route($base, '/deploy/preview', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'preview'],
            'permission_callback' => [$this, 'requireManageOptions'],
            'args'                => [
                'target' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Provider name to trigger the preview deploy on.',
                ],
                'branch' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Branch to deploy as preview.',
                ],
                'preview_token' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'veloom preview token to associate with this deploy.',
                ],
            ],
        ]]);
    }

    /**
     * Hard-floor permission check: requires manage_options capability.
     *
     * Deployment endpoints trigger production builds on external services
     * (Vercel, Netlify, Cloudflare Pages) and must never be callable without
     * an authenticated WordPress admin session, regardless of token auth state.
     */
    public function requireManageOptions(): bool|\WP_Error
    {
        if (! current_user_can('manage_options')) {
            return new \WP_Error(
                'veloom_forbidden',
                __('You do not have permission to manage veloom deployments.', 'veloom'),
                ['status' => 403]
            );
        }

        return true;
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /deploy/targets
     *
     * Returns all registered deployment providers and their configuration status.
     */
    public function targets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $targets = $this->manager->targets();

        return $this->respond([
            'total'   => count($targets),
            'targets' => $targets,
        ]);
    }

    /**
     * POST /deploy/trigger
     *
     * Triggers a production deployment on the specified provider (or all).
     * Respects debounce windows, maintenance windows, and post-type allowlists.
     */
    public function trigger(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $target = (string) $request->get_param('target');
        $force  = (bool) $request->get_param('force');
        $branch = (string) ($request->get_param('branch') ?? '');

        $options = ['force' => $force];
        if ($branch !== '') {
            $options['branch'] = $branch;
        }

        $result = $this->manager->trigger($target, $options);

        // 202 Accepted — deployment was queued/triggered asynchronously.
        $status = $result['triggered'] ? 202 : 200;

        return $this->respond($result, $status);
    }

    /**
     * GET /deploy/status
     *
     * Polls the most recent (or a specific) deploy status from the provider.
     */
    public function status(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $target   = (string) $request->get_param('target');
        $deployId = (string) ($request->get_param('deploy_id') ?? '');

        $status = $this->manager->status($target, $deployId !== '' ? $deployId : null);

        if (isset($status['error'])) {
            return $this->error('veloom_deploy_provider_not_found', $status['error'], 404);
        }

        return $this->respond(array_merge(['target' => $target], $status));
    }

    /**
     * POST /deploy/preview
     *
     * Triggers a preview / branch deployment and returns the preview URL
     * when the provider supports it. Pairs with the existing preview token system.
     */
    public function preview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $target       = (string) $request->get_param('target');
        $branch       = (string) ($request->get_param('branch') ?? '');
        $previewToken = (string) ($request->get_param('preview_token') ?? '');

        $options = [];
        if ($branch !== '') {
            $options['branch'] = $branch;
        }
        if ($previewToken !== '') {
            $options['preview_token'] = $previewToken;
        }

        $result = $this->manager->triggerPreview($target, $options);

        if (! $result['triggered']) {
            return $this->error('veloom_deploy_preview_failed', $result['message'], 422);
        }

        return $this->respond(array_merge(['target' => $target], $result), 202);
    }
}
