<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\OpenAPI\Generator;
use Veloom\SDK\AstroIntegrationGenerator;
use Veloom\SDK\BlockPreviewRenderer;
use Veloom\SDK\NextjsIntegrationGenerator;
use Veloom\SDK\NpmSdkPublisher;
use Veloom\SDK\NuxtModuleGenerator;
use Veloom\SDK\ReactHooksGenerator;
use Veloom\SDK\SdkPublishingWorkflow;
use Veloom\SDK\ZodSchemaGenerator;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the v0.10.0 SDK Ecosystem endpoints.
 *
 * Endpoints:
 *   GET /veloom/v1/sdk/zod       — Zod schema file
 *   GET /veloom/v1/sdk/react     — @veloom/react hooks source + package.json
 *   GET /veloom/v1/sdk/next      — @veloom/next integration source + package.json
 *   GET /veloom/v1/sdk/nuxt      — @veloom/nuxt module source + package.json
 *   GET /veloom/v1/sdk/astro     — @veloom/astro integration source + package.json
 *   GET /veloom/v1/sdk/npm       — @veloom/sdk package.json + tsconfig + publish workflow
 *   POST /veloom/v1/sdk/preview  — render block JSON → HTML
 *   GET /veloom/v1/sdk/workflows/next  — Next.js publish workflow + example app
 *   GET /veloom/v1/sdk/workflows/nuxt  — Nuxt 3 publish workflow + example app
 *   GET /veloom/v1/sdk/workflows/astro — Astro publish workflow + example app
 */
final class SdkEcosystemController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly Generator $openApiGenerator,
        private readonly ZodSchemaGenerator $zodGenerator,
        private readonly NpmSdkPublisher $npmPublisher,
        private readonly ReactHooksGenerator $reactGenerator,
        private readonly NextjsIntegrationGenerator $nextGenerator,
        private readonly NuxtModuleGenerator $nuxtGenerator,
        private readonly AstroIntegrationGenerator $astroGenerator,
        private readonly BlockPreviewRenderer $previewRenderer,
        private readonly ?SdkPublishingWorkflow $publishingWorkflow = null,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        register_rest_route($base, '/sdk/zod', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'zodSchema'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/react', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'reactSdk'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/next', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'nextSdk'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/nuxt', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'nuxtSdk'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/astro', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'astroSdk'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/npm', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'npmPackage'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/preview', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'blockPreview'],
            'permission_callback' => '__return_true',
            'args'                => [
                'blocks' => [
                    'type'     => 'array',
                    'required' => true,
                    'description' => 'Array of veloom block objects to render to HTML.',
                ],
            ],
        ]]);

        // Publishing workflows + example apps
        register_rest_route($base, '/sdk/workflows/next', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'nextWorkflow'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/workflows/nuxt', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'nuxtWorkflow'],
            'permission_callback' => '__return_true',
        ]]);

        register_rest_route($base, '/sdk/workflows/astro', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'astroWorkflow'],
            'permission_callback' => '__return_true',
        ]]);
    }

    public function zodSchema(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:zod';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_string($cached)) {
            return $this->textResponse($cached, 'application/typescript');
        }

        $doc    = $this->openApiGenerator->generate();
        $output = $this->zodGenerator->generate($doc);

        $this->cache->set('veloom_sdk', $cacheKey, $output, $this->ttl() * 4, ['sdk:collection']);

        return $this->textResponse($output, 'application/typescript');
    }

    public function reactSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:react';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'source'      => $this->reactGenerator->generate($doc),
            'packageJson' => $this->reactGenerator->generatePackageJson($doc),
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function nextSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:next';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'source'      => $this->nextGenerator->generate($doc),
            'packageJson' => $this->nextGenerator->generatePackageJson($doc),
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function nuxtSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:nuxt';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'module'      => $this->nuxtGenerator->generate($doc),
            'plugin'      => $this->nuxtGenerator->generatePlugin($doc),
            'composables' => $this->nuxtGenerator->generateComposables($doc),
            'packageJson' => $this->nuxtGenerator->generatePackageJson($doc),
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function astroSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:astro';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'source'      => $this->astroGenerator->generate($doc),
            'packageJson' => $this->astroGenerator->generatePackageJson($doc),
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function npmPackage(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:npm';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'packageJson'     => $this->npmPublisher->generatePackageJson($doc),
            'tsconfig'        => $this->npmPublisher->generateTsConfig(),
            'publishWorkflow' => $this->npmPublisher->generatePublishWorkflow(),
            'readme'          => $this->npmPublisher->generatePackageReadme($doc),
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function blockPreview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $blocks = $request->get_param('blocks');

        if (! is_array($blocks)) {
            return $this->error('veloom_invalid_blocks', 'blocks must be a JSON array of block objects.', 422);
        }

        $html = $this->previewRenderer->render($blocks);

        return $this->respond(['html' => $html]);
    }

    public function nextWorkflow(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:workflow:next';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'ciWorkflow' => $this->publishingWorkflow?->generateNextjsPublishWorkflow($doc) ?? '',
            'exampleApp' => $this->publishingWorkflow?->generateNextjsExampleApp($doc) ?? '',
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function nuxtWorkflow(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:workflow:nuxt';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'ciWorkflow' => $this->publishingWorkflow?->generateNuxtPublishWorkflow($doc) ?? '',
            'exampleApp' => $this->publishingWorkflow?->generateNuxtExampleApp($doc) ?? '',
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    public function astroWorkflow(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:workflow:astro';
        $cached   = $this->cache->get('veloom_sdk', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'ciWorkflow' => $this->publishingWorkflow?->generateAstroPublishWorkflow($doc) ?? '',
            'exampleApp' => $this->publishingWorkflow?->generateAstroExampleApp($doc) ?? '',
        ];

        $this->cache->set('veloom_sdk', $cacheKey, $data, $this->ttl() * 4, ['sdk:collection']);

        return $this->respond($data);
    }

    private function textResponse(string $content, string $contentType = 'text/plain'): WP_REST_Response
    {
        $response = new WP_REST_Response($content, 200);
        $response->header('Content-Type', $contentType . '; charset=UTF-8');
        return $response;
    }
}
