<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Contracts\ContentContractEngine;
use Veloom\Contracts\TypedContentRouter;
use Veloom\OpenAPI\Generator as OpenApiGenerator;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * ContractsController — Phase 27: Type-Safe Content Contracts.
 *
 * REST endpoints:
 *   POST /veloom/v1/contracts/validate         — validate a payload against a contract
 *   GET  /veloom/v1/contracts/{post_type}      — inferred contract for a post type
 *   GET  /veloom/v1/contracts/diff             — breaking-change diff between versions
 *   POST /veloom/v1/contracts/{post_type}/commit — pin the current contract as a snapshot
 *
 * All GET endpoints are cached under the `contracts:collection` tag.
 * The POST /validate endpoint is not cached (stateless, payload-driven).
 */
final class ContractsController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ContentContractEngine $contractEngine,
        private readonly TypedContentRouter $router,
        private readonly ?OpenApiGenerator $openApiGenerator = null,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // POST /contracts/validate
        register_rest_route($base, '/contracts/validate', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'validatePayload'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'post_type' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Post type slug to validate against.',
                ],
                'payload' => [
                    'type'        => 'object',
                    'required'    => true,
                    'description' => 'Content payload to validate (JSON object).',
                ],
            ],
        ]]);

        // GET /contracts/{post_type}
        register_rest_route($base, '/contracts/(?P<post_type>[a-z0-9_-]+)', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getContract'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'post_type' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Post type slug.',
                ],
            ],
        ]]);

        // GET /contracts/diff
        register_rest_route($base, '/contracts/diff', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'getDiff'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'from' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Version string to diff from (e.g. "2.0.0", "1.6.5").',
                ],
                'to' => [
                    'type'              => 'string',
                    'default'           => 'current',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Version string to diff to. Default: "current".',
                ],
            ],
        ]]);

        // POST /contracts/{post_type}/commit
        register_rest_route($base, '/contracts/(?P<post_type>[a-z0-9_-]+)/commit', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'commitContract'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'post_type' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Post type slug to commit the contract for.',
                ],
            ],
        ]]);

        // POST /contracts/refresh
        // Force an immediate drift-detection pass without waiting for the next publish.
        // Called automatically by the veloom/field_provider_updated action hook, and
        // available as a manual endpoint for developers and CI pipelines.
        register_rest_route($base, '/contracts/refresh', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'refresh'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * POST /contracts/validate
     *
     * Validates any content payload against the stored (or freshly inferred)
     * contract for the specified post type. Returns a structured diff of
     * every violation found — or an empty violations array on success.
     */
    public function validatePayload(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType = (string) $request->get_param('post_type');
        $payload  = $request->get_json_params();

        // Fall back to the 'payload' body param when the whole body is the envelope.
        if (empty($payload)) {
            $bodyParam = $request->get_param('payload');
            $payload   = is_array($bodyParam) ? $bodyParam : [];
        }

        if ($payload === []) {
            return $this->error('veloom_contracts_empty_payload', 'The payload parameter is required and must be a non-empty JSON object.', 400);
        }

        $violations = $this->contractEngine->validate($postType, $payload);

        return $this->respond([
            'post_type'  => $postType,
            'valid'      => $violations === [],
            'violations' => array_map(fn ($v) => $v->toArray(), $violations),
            'count'      => count($violations),
        ]);
    }

    /**
     * GET /contracts/{post_type}
     *
     * Returns the inferred contract for a post type: all fields, their types,
     * which are required, and which are nullable. The contract is derived from
     * WordPress core fields, all active custom field providers, and the live
     * OpenAPI spec. Automatically updated when fields change.
     */
    public function getContract(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType = (string) $request->get_param('post_type');

        $cacheKey = 'contracts:' . $postType;
        $cached   = $this->cache->get('veloom_contracts', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        // Return pinned contract if one exists, otherwise infer fresh.
        $contract = $this->contractEngine->loadContract($postType)
            ?? $this->contractEngine->inferContract($postType);

        $payload = $contract->toArray();

        $this->cache->set(
            'veloom_contracts',
            $cacheKey,
            $payload,
            $this->ttl(),
            ['contracts:collection', 'posts:collection']
        );

        return $this->respond($payload);
    }

    /**
     * GET /contracts/diff?from={version}&to={version}
     *
     * Returns a machine-readable list of breaking response shape changes
     * between two versions. Designed for CI integration:
     *
     * ```bash
     * GET /contracts/diff?from=2.0.0&to=current
     * ```
     */
    public function getDiff(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $from = (string) $request->get_param('from');
        $to   = (string) ($request->get_param('to') ?? 'current');

        if ($from === '') {
            return $this->error('veloom_contracts_missing_from', 'The "from" query parameter is required.', 400);
        }

        $cacheKey = "contracts:diff:{$from}:{$to}";
        $cached   = $this->cache->get('veloom_contracts', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $diff = $this->router->diffVersions($from, $to);

        $this->cache->set(
            'veloom_contracts',
            $cacheKey,
            $diff,
            $this->ttl(),
            ['contracts:collection']
        );

        return $this->respond($diff);
    }

    /**
     * POST /contracts/{post_type}/commit
     *
     * Pins the currently inferred contract as the stored snapshot for a post type.
     * If a previous snapshot exists and the new contract introduces breaking changes,
     * the `veloom/contract_violation` action fires.
     *
     * Requires `admin` scope.
     */
    public function commitContract(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postType = (string) $request->get_param('post_type');

        $committed = $this->contractEngine->commitContract($postType);

        // Bust the contracts cache for this post type.
        $this->cache->invalidateTags(['contracts:collection']);

        return $this->respond([
            'committed'  => true,
            'post_type'  => $postType,
            'version'    => $committed->version,
            'fingerprint' => $committed->fingerprint(),
            'fields'     => count($committed->fields),
            'created_at' => $committed->createdAt,
        ], 201);
    }

    /**
     * POST /contracts/refresh
     *
     * Force an immediate schema-drift detection pass against the live OpenAPI
     * spec without waiting for the next publish event. Designed for three use-cases:
     *
     *   1. A developer updated ACF field groups and wants immediate feedback.
     *   2. The `veloom/field_provider_updated` action is fired automatically by
     *      BootstrapPremium whenever ACF / CMB2 / Meta Box / Pods saves a field
     *      group — this endpoint is called internally by that hook via WP-Cron
     *      so it doesn't block the admin save request.
     *   3. CI pipelines can call `POST /contracts/refresh` after deploying schema
     *      changes to get a machine-readable drift report.
     *
     * Response:
     * {
     *   "refreshed":   true,
     *   "hasDrift":    false,
     *   "added":       [],
     *   "removed":     [],
     *   "changed":     [],
     *   "refreshedAt": "2026-09-05T12:00:00+00:00"
     * }
     */
    public function refresh(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (! $this->settings->isEnabled('enable_content_contracts')) {
            return $this->error('veloom_contracts_disabled', 'Content contracts are not enabled.', 403);
        }

        if ($this->openApiGenerator === null) {
            return $this->error('veloom_contracts_no_generator', 'OpenAPI generator is not available.', 500);
        }

        try {
            $doc    = $this->openApiGenerator->generate();
            $result = $this->contractEngine->checkDriftAndFire($doc);
        } catch (\Throwable $e) {
            return $this->error('veloom_contracts_refresh_failed', 'Schema refresh failed: ' . $e->getMessage(), 500);
        }

        // Bust contracts cache so GET /contracts/{type} returns fresh data.
        $this->cache->invalidateTags(['contracts:collection', 'openapi:collection']);

        return $this->respond([
            'refreshed'   => true,
            'hasDrift'    => (bool) ($result['hasDrift']  ?? false),
            'added'       => (array) ($result['added']    ?? []),
            'removed'     => (array) ($result['removed']  ?? []),
            'changed'     => (array) ($result['changed']  ?? []),
            'refreshedAt' => gmdate('c'),
        ]);
    }
}
