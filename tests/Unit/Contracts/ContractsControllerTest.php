<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Contracts;

use Veloom\API\Controllers\ContractsController;
use Veloom\Cache\Adapters\CacheAdapterInterface;
use Veloom\Cache\CacheManager;
use Veloom\Content\SchemaDriftDetector;
use Veloom\Contracts\ContentContractEngine;
use Veloom\Contracts\TypedContentRouter;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\OpenAPI\Generator;
use Veloom\OpenAPI\SchemaBuilder;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;
use WP_REST_Request;

/**
 * Unit tests for Phase 27 — ContractsController.
 */
final class ContractsControllerTest extends veloomTestCase
{
    private ContractsController $controller;
    private ContentContractEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $settings = new SettingsRepository();

        $this->engine = new ContentContractEngine(
            $settings,
            new FieldProviderRegistry([]),
            new SchemaDriftDetector($settings),
        );

        $router = new TypedContentRouter(
            new Generator($settings, new SchemaBuilder()),
            $this->engine,
        );

        $nullAdapter = new class implements CacheAdapterInterface {
            public function get(string $key): mixed { return false; }
            public function has(string $key): bool { return false; }
            public function set(string $group, string $key, mixed $value, int $ttl, array $tags = []): void {}
            public function delete(string $key): void {}
            public function invalidateTags(array $tags): void {}
            public function flushGroup(string $group): void {}
            public function flushAll(): void {}
            public function isAvailable(): bool { return true; }
            public function getDriverName(): string { return 'null'; }
        };

        $this->controller = new ContractsController(
            $settings,
            new CacheManager($nullAdapter),
            $this->engine,
            $router,
        );
    }

    // ------------------------------------------------------------------
    // GET /contracts/{post_type}
    // ------------------------------------------------------------------

    public function testGetContractReturns200WithContractStructure(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/contracts/post');
        $request->set_params(['post_type' => 'post']);

        $response = $this->controller->getContract($request);

        self::assertSame(200, $response->get_status());
        $data = $response->get_data();

        self::assertArrayHasKey('post_type', $data);
        self::assertArrayHasKey('version', $data);
        self::assertArrayHasKey('fingerprint', $data);
        self::assertArrayHasKey('fields', $data);
        self::assertArrayHasKey('created_at', $data);
    }

    public function testGetContractReturnsCorrectPostType(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/contracts/page');
        $request->set_params(['post_type' => 'page']);

        $data = $this->controller->getContract($request)->get_data();
        self::assertSame('page', $data['post_type']);
    }

    public function testGetContractFieldsContainCoreFields(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/contracts/post');
        $request->set_params(['post_type' => 'post']);

        $data   = $this->controller->getContract($request)->get_data();
        $fields = $data['fields'];

        self::assertArrayHasKey('id', $fields);
        self::assertArrayHasKey('title', $fields);
        self::assertArrayHasKey('slug', $fields);
    }

    // ------------------------------------------------------------------
    // POST /contracts/validate
    // ------------------------------------------------------------------

    public function testValidatePayloadReturnsValidForCorrectPayload(): void
    {
        $request = new WP_REST_Request('POST', '/veloom/v1/contracts/validate');
        $request->set_params([
            'post_type' => 'post',
            'payload'   => $this->validPayload(),
        ]);

        $response = $this->controller->validatePayload($request);

        self::assertSame(200, $response->get_status());
        $data = $response->get_data();
        self::assertTrue($data['valid']);
        self::assertSame([], $data['violations']);
    }

    public function testValidatePayloadReturnsViolationsForMissingRequired(): void
    {
        $payload = $this->validPayload();
        unset($payload['title']);

        $request = new WP_REST_Request('POST', '/veloom/v1/contracts/validate');
        $request->set_params(['post_type' => 'post', 'payload' => $payload]);

        $data = $this->controller->validatePayload($request)->get_data();

        self::assertFalse($data['valid']);
        self::assertGreaterThan(0, $data['count']);

        $violationFields = array_column($data['violations'], 'field');
        self::assertContains('title', $violationFields);
    }

    public function testValidatePayloadReturns400ForEmptyPayload(): void
    {
        $request = new WP_REST_Request('POST', '/veloom/v1/contracts/validate');
        $request->set_params(['post_type' => 'post', 'payload' => []]);

        $response = $this->controller->validatePayload($request);

        self::assertInstanceOf(\WP_Error::class, $response);
        self::assertSame('veloom_contracts_empty_payload', $response->get_error_code());
    }

    public function testValidatePayloadResponseHasRequiredKeys(): void
    {
        $request = new WP_REST_Request('POST', '/veloom/v1/contracts/validate');
        $request->set_params(['post_type' => 'post', 'payload' => $this->validPayload()]);

        $data = $this->controller->validatePayload($request)->get_data();

        foreach (['post_type', 'valid', 'violations', 'count'] as $key) {
            self::assertArrayHasKey($key, $data, "Response missing key '{$key}'.");
        }
    }

    // ------------------------------------------------------------------
    // GET /contracts/diff
    // ------------------------------------------------------------------

    public function testGetDiffReturns200WithDiffStructure(): void
    {
        $this->engine->commitContract('post');

        $request = new WP_REST_Request('GET', '/veloom/v1/contracts/diff');
        $request->set_params(['from' => '2.0.0', 'to' => 'current']);

        $response = $this->controller->getDiff($request);

        self::assertSame(200, $response->get_status());
        $data = $response->get_data();

        self::assertArrayHasKey('from', $data);
        self::assertArrayHasKey('to', $data);
        self::assertArrayHasKey('contract_diffs', $data);
        self::assertArrayHasKey('summary', $data);
    }

    public function testGetDiffReturns400WhenFromMissing(): void
    {
        $request = new WP_REST_Request('GET', '/veloom/v1/contracts/diff');
        $request->set_params(['from' => '']);

        $response = $this->controller->getDiff($request);

        self::assertInstanceOf(\WP_Error::class, $response);
        self::assertSame('veloom_contracts_missing_from', $response->get_error_code());
    }

    // ------------------------------------------------------------------
    // POST /contracts/{post_type}/commit
    // ------------------------------------------------------------------

    public function testCommitContractReturns201WithCommitInfo(): void
    {
        $request = new WP_REST_Request('POST', '/veloom/v1/contracts/post/commit');
        $request->set_params(['post_type' => 'post']);

        $response = $this->controller->commitContract($request);

        self::assertSame(201, $response->get_status());
        $data = $response->get_data();

        self::assertTrue($data['committed']);
        self::assertSame('post', $data['post_type']);
        self::assertArrayHasKey('version', $data);
        self::assertArrayHasKey('fingerprint', $data);
        self::assertArrayHasKey('fields', $data);
        self::assertArrayHasKey('created_at', $data);
    }

    public function testCommitContractPersistsToStorage(): void
    {
        $request = new WP_REST_Request('POST', '/veloom/v1/contracts/post/commit');
        $request->set_params(['post_type' => 'post']);

        $this->controller->commitContract($request);

        $stored = $this->engine->loadContract('post');
        self::assertNotNull($stored);
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function validPayload(): array
    {
        return [
            'id'          => 1,
            'type'        => 'post',
            'slug'        => 'test',
            'status'      => 'publish',
            'title'       => 'Test Post',
            'date'        => '2026-08-26T00:00:00+00:00',
            'dateGmt'     => '2026-08-26T00:00:00+00:00',
            'modified'    => '2026-08-26T00:00:00+00:00',
            'modifiedGmt' => '2026-08-26T00:00:00+00:00',
            'url'         => '/test',
            'author'      => null,
            'featuredImage' => null,
            'seo'         => null,
            'customFields' => [],
            'content'     => [],
        ];
    }
}
