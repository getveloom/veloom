<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Cache\CacheManager;
use TypeBlock\Observability\EdgeWorkerDocGenerator;
use TypeBlock\Observability\MetricsCollector;
use TypeBlock\Observability\Tracer;
use TypeBlock\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the v0.13.0 Performance & Observability Platform.
 *
 * GET /typeblock/v1/metrics                — Prometheus text metrics
 * GET /typeblock/v1/metrics/snapshot       — JSON metrics snapshot
 * GET /typeblock/v1/metrics/trace          — current request trace spans (admin)
 * GET /typeblock/v1/metrics/edge-patterns  — Cloudflare/Fastly edge worker code snippets
 */
final class ObservabilityController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly MetricsCollector $metrics,
        private readonly Tracer $tracer,
        private readonly EdgeWorkerDocGenerator $edgeDocGenerator,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

        register_rest_route($base, '/metrics', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'prometheusMetrics'],
            'permission_callback' => $this->authenticator?->maybeRequire('metrics') ?? '__return_true',
        ]]);

        register_rest_route($base, '/metrics/snapshot', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'metricsSnapshot'],
            'permission_callback' => $this->authenticator?->maybeRequire('metrics') ?? '__return_true',
        ]]);

        register_rest_route($base, '/metrics/trace', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'traceSpans'],
            'permission_callback' => $this->authenticator?->maybeRequire('metrics') ?? '__return_true',
        ]]);

        register_rest_route($base, '/metrics/edge-patterns', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'edgePatterns'],
            'permission_callback' => '__return_true',
        ]]);
    }

    public function prometheusMetrics(WP_REST_Request $request): WP_REST_Response
    {
        if (! $this->settings->isEnabled('enable_prometheus_metrics')) {
            return $this->respond(['error' => 'Prometheus metrics endpoint is disabled.'], 403);
        }

        $text     = $this->metrics->renderPrometheusText();
        $response = new WP_REST_Response($text, 200);
        $response->header('Content-Type', 'text/plain; version=0.0.4; charset=UTF-8');

        return $response;
    }

    public function metricsSnapshot(WP_REST_Request $request): WP_REST_Response
    {
        return $this->respond($this->metrics->snapshot());
    }

    public function traceSpans(WP_REST_Request $request): WP_REST_Response
    {
        if (! $this->settings->isEnabled('enable_telemetry')) {
            return $this->respond(['spans' => [], 'traceId' => null, 'message' => 'Telemetry is disabled.']);
        }

        return $this->respond([
            'traceId' => $this->tracer->getTraceId(),
            'spans'   => $this->tracer->getSpans(),
        ]);
    }

    public function edgePatterns(WP_REST_Request $request): WP_REST_Response
    {
        $apiUrl   = function_exists('home_url') ? rtrim((string) home_url('/'), '/') : '';
        $patterns = $this->edgeDocGenerator->generate($apiUrl);

        return $this->respond(['patterns' => $patterns]);
    }
}
