<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Contracts;

use Veloom\Content\SchemaDriftDetector;
use Veloom\Contracts\ContentContract;
use Veloom\Contracts\ContentContractEngine;
use Veloom\Contracts\ContractViolation;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Settings\SettingsRepository;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Unit tests for Phase 27 — ContentContractEngine.
 */
final class ContentContractEngineTest extends veloomTestCase
{
    private ContentContractEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = $this->makeEngine();
    }

    private function makeEngine(array $settings = []): ContentContractEngine
    {
        $repo = $this->settings($settings);
        return new ContentContractEngine(
            $repo,
            new FieldProviderRegistry([]),
            new SchemaDriftDetector($repo),
        );
    }

    // ------------------------------------------------------------------
    // ContentContract value object
    // ------------------------------------------------------------------

    public function testContractFingerprintIsConsistent(): void
    {
        $a = new ContentContract('post', '1.0.0', ['id' => ['type' => 'integer', 'required' => true, 'nullable' => false, 'description' => '']], gmdate('c'));
        $b = new ContentContract('post', '1.0.0', ['id' => ['type' => 'integer', 'required' => true, 'nullable' => false, 'description' => '']], gmdate('c'));

        self::assertSame($a->fingerprint(), $b->fingerprint());
    }

    public function testContractFingerprintDiffersOnFieldChange(): void
    {
        $a = new ContentContract('post', '1.0.0', ['id' => ['type' => 'integer']], gmdate('c'));
        $b = new ContentContract('post', '1.0.0', ['id' => ['type' => 'string']], gmdate('c'));

        self::assertNotSame($a->fingerprint(), $b->fingerprint());
    }

    public function testContractToArrayContainsExpectedKeys(): void
    {
        $c = new ContentContract('post', '1.0.0', [], gmdate('c'));
        $arr = $c->toArray();

        foreach (['post_type', 'version', 'fingerprint', 'fields', 'created_at'] as $key) {
            self::assertArrayHasKey($key, $arr, "Expected key '{$key}' in contract toArray().");
        }
    }

    public function testContractFromArrayRoundTrip(): void
    {
        $original = new ContentContract('post', '2.0.0', ['title' => ['type' => 'string', 'required' => true, 'nullable' => false, 'description' => 'Post title.']], gmdate('c'));
        $restored = ContentContract::fromArray($original->toArray());

        self::assertSame($original->postType, $restored->postType);
        self::assertSame($original->version, $restored->version);
        self::assertSame($original->fingerprint(), $restored->fingerprint());
    }

    // ------------------------------------------------------------------
    // Contract inference
    // ------------------------------------------------------------------

    public function testInferContractContainsAllCoreFields(): void
    {
        $contract = $this->engine->inferContract('post');

        $coreFields = ['id', 'type', 'slug', 'status', 'title', 'date', 'dateGmt', 'modified', 'modifiedGmt', 'url'];

        foreach ($coreFields as $field) {
            self::assertArrayHasKey($field, $contract->fields, "Core field '{$field}' missing from inferred contract.");
        }
    }

    public function testInferContractPostTypeIsSet(): void
    {
        $contract = $this->engine->inferContract('page');
        self::assertSame('page', $contract->postType);
    }

    public function testInferContractHasVersion(): void
    {
        $contract = $this->engine->inferContract('post');
        self::assertNotEmpty($contract->version);
    }

    public function testInferContractFieldsAreTyped(): void
    {
        $contract = $this->engine->inferContract('post');

        foreach ($contract->fields as $field => $def) {
            self::assertArrayHasKey('type', $def, "Field '{$field}' missing 'type' key.");
            self::assertArrayHasKey('required', $def, "Field '{$field}' missing 'required' key.");
            self::assertArrayHasKey('nullable', $def, "Field '{$field}' missing 'nullable' key.");
        }
    }

    public function testInferContractCanBeAugmentedViaFilter(): void
    {
        add_filter('veloom/contract_fields_post', function (array $fields): array {
            $fields['custom_brand_field'] = [
                'type'        => 'string',
                'required'    => false,
                'nullable'    => true,
                'description' => 'Brand-specific field.',
            ];
            return $fields;
        });

        $contract = $this->engine->inferContract('post');

        self::assertArrayHasKey('custom_brand_field', $contract->fields);
        remove_all_filters('veloom/contract_fields_post');
    }

    // ------------------------------------------------------------------
    // Payload validation
    // ------------------------------------------------------------------

    public function testValidateReturnsNoViolationsForValidPayload(): void
    {
        $violations = $this->engine->validate('post', $this->validPostPayload());
        self::assertSame([], $violations);
    }

    public function testValidateDetectsMissingRequiredField(): void
    {
        $payload = $this->validPostPayload();
        unset($payload['title']); // title is required

        $violations = $this->engine->validate('post', $payload);

        $types = array_map(fn (ContractViolation $v) => $v->type, $violations);
        self::assertContains('missing_required', $types);

        $fields = array_map(fn (ContractViolation $v) => $v->field, $violations);
        self::assertContains('title', $fields);
    }

    public function testValidateDetectsTypeMismatch(): void
    {
        $payload        = $this->validPostPayload();
        $payload['id']  = 'not-an-integer'; // id must be integer

        $violations = $this->engine->validate('post', $payload);

        $types = array_map(fn (ContractViolation $v) => $v->type, $violations);
        self::assertContains('type_mismatch', $types);
    }

    public function testValidateAllowsNullableFieldToBeNull(): void
    {
        $payload             = $this->validPostPayload();
        $payload['seo']      = null; // seo is nullable

        $violations = $this->engine->validate('post', $payload);
        self::assertSame([], $violations);
    }

    public function testValidateAllowsMissingOptionalField(): void
    {
        $payload = $this->validPostPayload();
        unset($payload['excerpt']); // excerpt is optional

        $violations = $this->engine->validate('post', $payload);
        self::assertSame([], $violations);
    }

    public function testViolationToArrayContainsExpectedKeys(): void
    {
        $v = new ContractViolation('title', 'missing_required', 'Required field "title" is missing.', 'string', null);
        $arr = $v->toArray();

        foreach (['field', 'type', 'message', 'expected', 'actual'] as $key) {
            self::assertArrayHasKey($key, $arr, "Violation array missing key '{$key}'.");
        }
    }

    // ------------------------------------------------------------------
    // Breaking-change detection
    // ------------------------------------------------------------------

    public function testDetectBreakingChangesNoneWhenIdentical(): void
    {
        $contract = $this->engine->inferContract('post');
        $breaking = $this->engine->detectBreakingChanges($contract, $contract);

        self::assertSame([], $breaking);
    }

    public function testDetectBreakingChangesFindsRemovedRequiredField(): void
    {
        $old = new ContentContract('post', '1.0.0', [
            'title' => ['type' => 'string', 'required' => true, 'nullable' => false, 'description' => ''],
            'id'    => ['type' => 'integer', 'required' => true, 'nullable' => false, 'description' => ''],
        ], gmdate('c'));

        $new = new ContentContract('post', '1.0.1', [
            'id' => ['type' => 'integer', 'required' => true, 'nullable' => false, 'description' => ''],
        ], gmdate('c'));

        $breaking = $this->engine->detectBreakingChanges($old, $new);

        self::assertNotEmpty($breaking);
        self::assertSame('missing_required', $breaking[0]->type);
        self::assertSame('title', $breaking[0]->field);
    }

    public function testDetectBreakingChangesFindsTypeChange(): void
    {
        $old = new ContentContract('post', '1.0.0', [
            'score' => ['type' => 'integer', 'required' => false, 'nullable' => false, 'description' => ''],
        ], gmdate('c'));

        $new = new ContentContract('post', '1.0.1', [
            'score' => ['type' => 'string', 'required' => false, 'nullable' => false, 'description' => ''],
        ], gmdate('c'));

        $breaking = $this->engine->detectBreakingChanges($old, $new);

        self::assertNotEmpty($breaking);
        self::assertSame('type_mismatch', $breaking[0]->type);
        self::assertSame('integer', $breaking[0]->expected);
        self::assertSame('string', $breaking[0]->actual);
    }

    public function testDetectBreakingChangesIgnoresNewAddedFields(): void
    {
        $old = new ContentContract('post', '1.0.0', [
            'id' => ['type' => 'integer', 'required' => true, 'nullable' => false, 'description' => ''],
        ], gmdate('c'));

        $new = new ContentContract('post', '1.0.1', [
            'id'       => ['type' => 'integer', 'required' => true,  'nullable' => false, 'description' => ''],
            'new_field' => ['type' => 'string',  'required' => false, 'nullable' => true,  'description' => ''],
        ], gmdate('c'));

        $breaking = $this->engine->detectBreakingChanges($old, $new);
        self::assertSame([], $breaking);
    }

    // ------------------------------------------------------------------
    // Contract storage
    // ------------------------------------------------------------------

    public function testCommitAndLoadContract(): void
    {
        $committed = $this->engine->commitContract('post');

        self::assertSame('post', $committed->postType);
        self::assertNotEmpty($committed->version);

        $loaded = $this->engine->loadContract('post');

        self::assertNotNull($loaded);
        self::assertSame($committed->fingerprint(), $loaded->fingerprint());
    }

    public function testLoadContractReturnsNullWhenNotStored(): void
    {
        $result = $this->engine->loadContract('nonexistent_post_type');
        self::assertNull($result);
    }

    public function testLoadAllContractsReturnsStoredContracts(): void
    {
        $this->engine->commitContract('post');
        $this->engine->commitContract('page');

        $all = $this->engine->loadAllContracts();

        self::assertArrayHasKey('post', $all);
        self::assertArrayHasKey('page', $all);
    }

    public function testCommitFiresViolationActionOnBreakingChange(): void
    {
        // First commit — establishes baseline.
        $this->engine->commitContract('post');

        // Override the filter to introduce a breaking type change.
        add_filter('veloom/contract_fields_post', function (array $fields): array {
            $fields['id'] = ['type' => 'string', 'required' => true, 'nullable' => false, 'description' => '']; // was integer
            return $fields;
        });

        $actionFired   = false;
        $violationCount = 0;

        add_action('veloom/contract_violation', function (string $postType, array $violations) use (&$actionFired, &$violationCount): void {
            $actionFired    = true;
            $violationCount = count($violations);
        }, 10, 2);

        $this->engine->commitContract('post');

        self::assertTrue($actionFired, 'veloom/contract_violation action was not fired on breaking change.');
        self::assertGreaterThan(0, $violationCount);

        remove_all_filters('veloom/contract_fields_post');
        remove_all_actions('veloom/contract_violation');
    }

    // ------------------------------------------------------------------
    // TypeScript export
    // ------------------------------------------------------------------

    public function testExportTypeScriptContainsInterfaceDeclaration(): void
    {
        $this->engine->commitContract('post');
        $ts = $this->engine->exportTypeScript(['post']);

        self::assertStringContainsString('export interface VeloomPostContract', $ts);
    }

    public function testExportTypeScriptContainsVeloomContentContractUnion(): void
    {
        $this->engine->commitContract('post');
        $this->engine->commitContract('page');

        $ts = $this->engine->exportTypeScript();

        self::assertStringContainsString('VeloomContentContract', $ts);
    }

    public function testExportTypeScriptContainsGeneratorComment(): void
    {
        $this->engine->commitContract('post');
        $ts = $this->engine->exportTypeScript(['post']);

        self::assertStringContainsString('Generated by veloom ContentContractEngine', $ts);
    }

    public function testExportTypeScriptFallsBackToInferredContractsWhenNoneStored(): void
    {
        // No contracts committed — should infer from exposed_post_types setting.
        $ts = $this->engine->exportTypeScript();

        // Should contain at least the post interface (default exposed type).
        self::assertStringContainsString('VeloomPostContract', $ts);
    }

    // ------------------------------------------------------------------
    // Diff
    // ------------------------------------------------------------------

    public function testDiffReturnsSummaryStructure(): void
    {
        $this->engine->commitContract('post');
        $diff = $this->engine->diff('2.0.0');

        self::assertArrayHasKey('from', $diff);
        self::assertArrayHasKey('to', $diff);
        self::assertArrayHasKey('diffs', $diff);
        self::assertArrayHasKey('summary', $diff);
        self::assertSame('2.0.0', $diff['from']);
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function validPostPayload(): array
    {
        return [
            'id'          => 42,
            'type'        => 'post',
            'slug'        => 'hello-world',
            'status'      => 'publish',
            'title'       => 'Hello World',
            'date'        => '2026-08-26T10:00:00+00:00',
            'dateGmt'     => '2026-08-26T10:00:00+00:00',
            'modified'    => '2026-08-26T10:00:00+00:00',
            'modifiedGmt' => '2026-08-26T10:00:00+00:00',
            'url'         => '/blog/hello-world',
            'author'      => null,
            'featuredImage' => null,
            'seo'         => null,
            'customFields' => [],
            'content'     => [],
        ];
    }
}
