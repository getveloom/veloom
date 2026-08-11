<?php

declare(strict_types=1);

namespace TypeBlock\API\Controllers;

use TypeBlock\Cache\CacheManager;
use TypeBlock\OpenAPI\Generator;
use TypeBlock\SDK\AstroIntegrationGenerator;
use TypeBlock\SDK\BlockPreviewRenderer;
use TypeBlock\SDK\NextjsIntegrationGenerator;
use TypeBlock\SDK\NpmSdkPublisher;
use TypeBlock\SDK\NuxtModuleGenerator;
use TypeBlock\SDK\ReactHooksGenerator;
use TypeBlock\SDK\SdkPublishingWorkflow;
use TypeBlock\SDK\ZodSchemaGenerator;
use TypeBlock\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for the v0.10.0 SDK Ecosystem endpoints.
 *
 * Endpoints:
 *   GET /typeblock/v1/sdk/zod       — Zod schema file
 *   GET /typeblock/v1/sdk/react     — @typeblock/react hooks source + package.json
 *   GET /typeblock/v1/sdk/next      — @typeblock/next integration source + package.json
 *   GET /typeblock/v1/sdk/nuxt      — @typeblock/nuxt module source + package.json
 *   GET /typeblock/v1/sdk/astro     — @typeblock/astro integration source + package.json
 *   GET /typeblock/v1/sdk/npm       — @typeblock/sdk package.json + tsconfig + publish workflow
 *   POST /typeblock/v1/sdk/preview  — render block JSON → HTML
 *   GET /typeblock/v1/sdk/workflows/next  — Next.js publish workflow + example app
 *   GET /typeblock/v1/sdk/workflows/nuxt  — Nuxt 3 publish workflow + example app
 *   GET /typeblock/v1/sdk/workflows/astro — Astro publish workflow + example app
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
        private readonly SdkPublishingWorkflow $publishingWorkflow = new SdkPublishingWorkflow(),
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = 'typeblock/v1';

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
                    'description' => 'Array of TypeBlock block objects to render to HTML.',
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
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_string($cached)) {
            return $this->textResponse($cached, 'application/typescript');
        }

        $doc    = $this->openApiGenerator->generate();
        $output = $this->zodGenerator->generate($doc);

        $this->cache->set($cacheKey, $output, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->textResponse($output, 'application/typescript');
    }

    public function reactSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:react';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'source'      => $this->reactGenerator->generate($doc),
            'packageJson' => $this->reactGenerator->generatePackageJson($doc),
        ];

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function nextSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:next';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'source'      => $this->nextGenerator->generate($doc),
            'packageJson' => $this->nextGenerator->generatePackageJson($doc),
        ];

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function nuxtSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:nuxt';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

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

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function astroSdk(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:astro';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'source'      => $this->astroGenerator->generate($doc),
            'packageJson' => $this->astroGenerator->generatePackageJson($doc),
        ];

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function npmPackage(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:npm';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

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

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function blockPreview(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $blocks = $request->get_param('blocks');

        if (! is_array($blocks)) {
            return $this->error('typeblock_invalid_blocks', 'blocks must be a JSON array of block objects.', 422);
        }

        $html = $this->previewRenderer->render($blocks);

        return $this->respond(['html' => $html]);
    }

    public function nextWorkflow(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:workflow:next';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'ciWorkflow'  => $this->publishingWorkflow->generateNextjsPublishWorkflow($doc),
            'exampleApp'  => $this->publishingWorkflow->generateNextjsExampleApp($doc),
        ];

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function nuxtWorkflow(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:workflow:nuxt';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'ciWorkflow'  => $this->publishingWorkflow->generateNuxtPublishWorkflow($doc),
            'exampleApp'  => $this->publishingWorkflow->generateNuxtExampleApp($doc),
        ];

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    public function astroWorkflow(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'sdk:workflow:astro';
        $cached   = $this->cache->get($cacheKey, 'typeblock_sdk');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $doc  = $this->openApiGenerator->generate();
        $data = [
            'ciWorkflow'  => $this->publishingWorkflow->generateAstroPublishWorkflow($doc),
            'exampleApp'  => $this->publishingWorkflow->generateAstroExampleApp($doc),
        ];

        $this->cache->set($cacheKey, $data, $this->ttl() * 4, 'typeblock_sdk', ['sdk:collection']);

        return $this->respond($data);
    }

    private function textResponse(string $content, string $contentType = 'text/plain'): WP_REST_Response
    {
        $response = new WP_REST_Response($content, 200);
        $response->header('Content-Type', $contentType . '; charset=UTF-8');
        return $response;
    }
}
