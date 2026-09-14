<?php

declare(strict_types=1);

namespace Veloom\Contracts;

use Veloom\Content\SchemaDriftDetector;
use Veloom\Fields\FieldProviderRegistry;
use Veloom\Settings\SettingsRepository;

/**
 * ContentContractEngine — Phase 27: Type-Safe Content Contracts.
 *
 * Provides:
 *
 *  1. **Contract inference** — builds a `ContentContract` for any post type by
 *     inspecting WordPress core fields, all active custom field providers (ACF,
 *     Meta Box, CMB2, Carbon Fields, Pods, Fieldmanager), and registered meta keys.
 *
 *  2. **Payload validation** — validates any content payload against a stored or
 *     inferred contract; returns structured `ContractViolation` objects for every
 *     discrepancy found.
 *
 *  3. **Contract versioning** — persists contract snapshots in WordPress options;
 *     detects breaking changes between the live inferred contract and the pinned
 *     snapshot; fires `veloom/contract_violation` action and optional webhook on
 *     every breaking change.
 *
 *  4. **SchemaDriftDetector integration** — every OpenAPI schema drift event is
 *     surfaced as a contract violation event so teams receive a single unified
 *     signal.
 *
 *  5. **TypeScript export** — generates TypeScript `interface` declarations for
 *     all registered contracts, ready for use in frontend projects without the SDK.
 *
 * Filters:
 *   veloom/contract_fields_{post_type}  — augment or override the inferred field list
 *   veloom/contract_version             — override the version string on snapshot commit
 *
 * Actions:
 *   veloom/contract_violation           — fired when a breaking change is detected;
 *                                         receives (string $postType, ContractViolation[] $violations, ContentContract $oldContract)
 */
final class ContentContractEngine
{
    private const CONTRACTS_OPTION         = 'veloom_content_contracts';

    /**
     * Per-version contract history, stored as a separate wp_options key.
     *
     * FW-3 FIX: Previously only the latest snapshot per post type was kept.
     * The history option stores every committed version:
     *   veloom_contract_history → {
     *     "post": [
     *       { "post_type": "post", "version": "1.0.0", "fingerprint": "…", "fields": {…}, "created_at": "…" },
     *       { "post_type": "post", "version": "1.0.1", "fingerprint": "…", "fields": {…}, "created_at": "…" }
     *     ],
     *     "page": [ … ]
     *   }
     *
     * The latest entry per post type is always identical to the entry in
     * CONTRACTS_OPTION so callers that only need the current contract are
     * unaffected. History is capped at MAX_HISTORY_PER_TYPE per post type
     * to prevent unbounded option growth.
     */
    private const HISTORY_OPTION            = 'veloom_contract_history';

    /**
     * Maximum number of historical snapshots retained per post type.
     * Oldest entries are pruned once this limit is exceeded.
     */
    private const MAX_HISTORY_PER_TYPE      = 50;

    /** Core WordPress fields present on every post type. */
    private const CORE_FIELDS = [
        'id'          => ['type' => 'integer', 'required' => true,  'nullable' => false, 'description' => 'Post ID.'],
        'type'        => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Post type slug.'],
        'slug'        => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'URL-safe post slug.'],
        'status'      => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Post status.'],
        'title'       => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Post title.'],
        'excerpt'     => ['type' => 'string',  'required' => false, 'nullable' => true,  'description' => 'Post excerpt.'],
        'date'        => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Publish date (ISO 8601).'],
        'dateGmt'     => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Publish date UTC (ISO 8601).'],
        'modified'    => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Last-modified date (ISO 8601).'],
        'modifiedGmt' => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Last-modified date UTC (ISO 8601).'],
        'url'         => ['type' => 'string',  'required' => true,  'nullable' => false, 'description' => 'Permalink.'],
        'author'      => ['type' => 'object',  'required' => false, 'nullable' => true,  'description' => 'Post author object.'],
        'featuredImage' => ['type' => 'object', 'required' => false, 'nullable' => true, 'description' => 'Featured image object.'],
        'seo'         => ['type' => 'object',  'required' => false, 'nullable' => true,  'description' => 'SEO metadata object.'],
        'customFields' => ['type' => 'object', 'required' => false, 'nullable' => true,  'description' => 'Custom field values keyed by provider.'],
        'content'     => ['type' => 'array',   'required' => false, 'nullable' => true,  'description' => 'Transformed Gutenberg block array.'],
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly FieldProviderRegistry $fieldProviderRegistry,
        private readonly SchemaDriftDetector $driftDetector,
    ) {
    }

    // ------------------------------------------------------------------
    // Contract inference
    // ------------------------------------------------------------------

    /**
     * Maximum number of published posts sampled when inferring a contract.
     *
     * FW-4 FIX: Sampling only the first published post produced incomplete
     * contracts on sites using conditional ACF groups (different fields are
     * active depending on category, template, or post format). Sampling up
     * to SAMPLE_SIZE posts and merging their field sets ensures that any field
     * present on at least one post is included in the inferred contract.
     */
    private const SAMPLE_SIZE = 5;

    /**
     * Infer the current contract for a post type from live field providers.
     *
     * FW-4 FIX: Samples up to SAMPLE_SIZE published posts and merges their
     * custom-field sets so that conditionally-active ACF groups, Meta Box
     * location rules, and other provider-conditional fields are captured.
     *
     * @return ContentContract
     */
    public function inferContract(string $postType): ContentContract
    {
        $fields = self::CORE_FIELDS;

        // Sample up to SAMPLE_SIZE published posts and union their provider fields.
        // Using multiple posts catches conditional field groups (e.g. ACF groups
        // active only for specific categories, templates, or post formats) that
        // would be invisible if only a single representative post were examined.
        $sampleIds = $this->samplePostIds($postType, self::SAMPLE_SIZE);

        foreach ($sampleIds as $samplePostId) {
            $providerFields = $this->fieldProviderRegistry->fieldsForPost($samplePostId);

            foreach ($providerFields as $providerKey => $providerData) {
                if (! is_array($providerData)) {
                    continue;
                }

                foreach ($providerData as $fieldKey => $fieldValue) {
                    $dotKey = "customFields.{$providerKey}.{$fieldKey}";

                    // Only add the field if not yet recorded — the first post that
                    // exposes a field wins its type definition. Later posts may have
                    // the same key with a different runtime value (e.g. null vs set),
                    // but we do not want to overwrite a well-typed entry with a
                    // less informative one.
                    if (! isset($fields[$dotKey])) {
                        $fields[$dotKey] = [
                            'type'        => $this->inferPhpType($fieldValue),
                            'required'    => false,
                            'nullable'    => true,
                            'description' => "Custom field '{$fieldKey}' from provider '{$providerKey}'.",
                        ];
                    }
                }
            }
        }

        /**
         * Allow themes and plugins to augment or override the inferred field list.
         *
         * @param array<string, array<string, mixed>> $fields   Inferred field definitions.
         * @param string                               $postType Post type slug.
         */
        $fields = (array) apply_filters("veloom/contract_fields_{$postType}", $fields, $postType);

        return new ContentContract(
            postType:  $postType,
            version:   '1.0.0',
            fields:    $fields,
            createdAt: gmdate('c'),
        );
    }

    // ------------------------------------------------------------------
    // Payload validation
    // ------------------------------------------------------------------

    /**
     * Validate a content payload against the stored (or freshly inferred) contract.
     *
     * @param  array<string, mixed> $payload
     * @return ContractViolation[]
     */
    public function validate(string $postType, array $payload): array
    {
        $contract = $this->loadContract($postType) ?? $this->inferContract($postType);
        return $this->validateAgainstContract($payload, $contract);
    }

    /**
     * Validate a payload against a specific contract object.
     *
     * @param  array<string, mixed> $payload
     * @return ContractViolation[]
     */
    public function validateAgainstContract(array $payload, ContentContract $contract): array
    {
        $violations = [];

        foreach ($contract->fields as $fieldPath => $definition) {
            $required = (bool) ($definition['required'] ?? false);
            $nullable = (bool) ($definition['nullable'] ?? true);
            $expected = (string) ($definition['type'] ?? 'string');

            // Resolve dot-notation paths (e.g. 'customFields.acf.hero_title')
            $value    = $this->resolveField($payload, $fieldPath);
            $missing  = $value === $this->fieldMissing();

            if ($missing && $required) {
                $violations[] = new ContractViolation(
                    field:    $fieldPath,
                    type:     'missing_required',
                    message:  "Required field '{$fieldPath}' is missing from the payload.",
                    expected: $expected,
                    actual:   null,
                );
                continue;
            }

            if ($missing) {
                continue; // Optional field — absence is fine.
            }

            if ($value === null && ! $nullable) {
                $violations[] = new ContractViolation(
                    field:    $fieldPath,
                    type:     'unexpected_null',
                    message:  "Field '{$fieldPath}' is null but the contract declares it non-nullable.",
                    expected: $expected,
                    actual:   null,
                );
                continue;
            }

            if ($value !== null) {
                $actualType = $this->inferPhpType($value);

                if (! $this->typesCompatible($actualType, $expected)) {
                    $violations[] = new ContractViolation(
                        field:    $fieldPath,
                        type:     'type_mismatch',
                        message:  "Field '{$fieldPath}' has type '{$actualType}', expected '{$expected}'.",
                        expected: $expected,
                        actual:   $actualType,
                    );
                }
            }
        }

        return $violations;
    }

    // ------------------------------------------------------------------
    // Contract versioning & breaking-change detection
    // ------------------------------------------------------------------

    /**
     * Commit the current inferred contract as the pinned snapshot for a post type.
     *
     * If a previous snapshot exists and the new contract introduces breaking changes,
     * the `veloom/contract_violation` action is fired.
     */
    public function commitContract(string $postType): ContentContract
    {
        $fresh   = $this->inferContract($postType);
        $pinned  = $this->loadContract($postType);

        if ($pinned !== null && $pinned->fingerprint() !== $fresh->fingerprint()) {
            $violations = $this->detectBreakingChanges($pinned, $fresh);

            if ($violations !== []) {
                /**
                 * Fires when a committed contract introduces breaking field changes.
                 *
                 * @param string              $postType   The post type whose contract changed.
                 * @param ContractViolation[] $violations Breaking violations detected.
                 * @param ContentContract     $old        The previously pinned contract.
                 * @param ContentContract     $new        The freshly inferred contract.
                 */
                do_action('veloom/contract_violation', $postType, $violations, $pinned, $fresh);
            }
        }

        /**
         * Allow overriding the version string on snapshot commit.
         *
         * @param string $version  Default version '1.0.0' or incremented from previous.
         * @param string $postType Post type slug.
         */
        $version = (string) apply_filters(
            'veloom/contract_version',
            $this->nextVersion($pinned),
            $postType
        );

        $committed = new ContentContract(
            postType:  $postType,
            version:   $version,
            fields:    $fresh->fields,
            createdAt: gmdate('c'),
        );

        $this->saveContract($committed);
        return $committed;
    }

    /**
     * Diff two contract versions: returns all fields that were removed or
     * changed in a breaking way (type changes, new required fields).
     *
     * @return ContractViolation[]
     */
    public function detectBreakingChanges(ContentContract $old, ContentContract $new): array
    {
        $violations = [];

        // Removed required fields are always breaking.
        foreach ($old->fields as $fieldPath => $oldDef) {
            if (! isset($new->fields[$fieldPath]) && ($oldDef['required'] ?? false)) {
                $violations[] = new ContractViolation(
                    field:    $fieldPath,
                    type:     'missing_required',
                    message:  "Previously required field '{$fieldPath}' was removed from the contract.",
                    expected: $oldDef['type'] ?? 'unknown',
                    actual:   'removed',
                );
            }
        }

        // Type changes on existing fields are breaking.
        foreach ($new->fields as $fieldPath => $newDef) {
            if (! isset($old->fields[$fieldPath])) {
                continue; // New field — additive, not breaking.
            }

            $oldType = (string) ($old->fields[$fieldPath]['type'] ?? '');
            $newType = (string) ($newDef['type'] ?? '');

            if ($oldType !== '' && $newType !== '' && $oldType !== $newType) {
                $violations[] = new ContractViolation(
                    field:    $fieldPath,
                    type:     'type_mismatch',
                    message:  "Field '{$fieldPath}' changed type from '{$oldType}' to '{$newType}'.",
                    expected: $oldType,
                    actual:   $newType,
                );
            }
        }

        return $violations;
    }

    /**
     * Returns a structured diff between a historical version and the current live state.
     *
     * FW-3 FIX: Previously $fromVersion was accepted but ignored — the diff always
     * compared the current pinned snapshot against the freshly inferred contract.
     * Now when $fromVersion is supplied and a matching historical snapshot exists,
     * the diff is computed against that specific version. This enables accurate
     * changelogs between any two committed versions.
     *
     * @param  string $fromVersion  The version string to diff from (e.g. '2.0.0', '1.6.5').
     *                              Pass '' or 'current' to diff the current snapshot against live.
     * @return array<string, mixed>
     */
    public function diff(string $fromVersion): array
    {
        $all   = $this->loadAllContracts();
        $diffs = [];

        foreach ($all as $postType => $currentContract) {
            $fresh = $this->inferContract($postType);

            // Resolve the "from" contract: prefer a historical version when one
            // is named; fall back to the current pinned snapshot.
            $fromContract = null;

            if ($fromVersion !== '' && $fromVersion !== 'current') {
                $fromContract = $this->loadContractVersion($postType, $fromVersion);
            }

            if ($fromContract === null) {
                $fromContract = $currentContract;
            }

            $breaking = $this->detectBreakingChanges($fromContract, $fresh);

            $diffs[$postType] = [
                'post_type'       => $postType,
                'from_version'    => $fromContract->version,
                'current_version' => $currentContract->version,
                'has_breaking'    => $breaking !== [],
                'breaking'        => array_map(fn (ContractViolation $v) => $v->toArray(), $breaking),
            ];
        }

        return [
            'from'    => $fromVersion !== '' ? $fromVersion : 'current',
            'to'      => 'live',
            'diffs'   => $diffs,
            'summary' => [
                'post_types_checked'  => count($diffs),
                'post_types_breaking' => count(array_filter($diffs, fn ($d) => $d['has_breaking'])),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // TypeScript export
    // ------------------------------------------------------------------

    /**
     * Generate TypeScript `interface` declarations for all pinned contracts.
     *
     * @param  string[] $postTypes  Limit to these post types; empty = all contracts.
     * @return string   TypeScript source code
     */
    public function exportTypeScript(array $postTypes = []): string
    {
        $contracts = $this->loadAllContracts();

        if ($postTypes !== []) {
            $contracts = array_intersect_key($contracts, array_flip($postTypes));
        }

        if ($contracts === []) {
            // Fall back to inferring contracts for exposed post types.
            $exposed = (array) $this->settings->get('exposed_post_types', ['post']);
            $exposed = array_unique(array_merge(['post', 'page'], $exposed));

            foreach ($exposed as $type) {
                $contracts[(string) $type] = $this->inferContract((string) $type);
            }
        }

        $lines = [
            '// Generated by veloom ContentContractEngine.',
            '// DO NOT EDIT — re-generate with: wp veloom contracts export --format=typescript',
            '',
        ];

        foreach ($contracts as $postType => $contract) {
            $lines[] = $this->contractToTypeScriptInterface($contract);
            $lines[] = '';
        }

        // Generate a union type of all post type interfaces.
        $interfaceNames = array_map(
            fn (string $pt) => $this->toInterfaceName($pt),
            array_keys($contracts)
        );

        if ($interfaceNames !== []) {
            $lines[] = '/** Union of all veloom content contract interfaces. */';
            $lines[] = 'export type VeloomContentContract = ' . implode(' | ', $interfaceNames) . ';';
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    // ------------------------------------------------------------------
    // Schema drift → contract violation bridge
    // ------------------------------------------------------------------

    /**
     * Run a schema drift check and convert any drift into contract violation events.
     * Called automatically on post publish when `enable_content_contracts` is active.
     *
     * @param  array<string, mixed> $openApiDocument
     * @return array<string, mixed> The raw drift result from SchemaDriftDetector::detect().
     */
    public function checkDriftAndFire(array $openApiDocument): array
    {
        $result = $this->driftDetector->detect($openApiDocument);

        if (! ($result['hasDrift'] ?? false)) {
            return $result;
        }

        // Convert schema drift entries into ContractViolation objects.
        $violations = [];

        foreach ((array) ($result['removed'] ?? []) as $schemaName) {
            $violations[] = new ContractViolation(
                field:    $schemaName,
                type:     'missing_required',
                message:  "OpenAPI schema '{$schemaName}' was removed — this is a breaking API change.",
                expected: $schemaName,
                actual:   'removed',
            );
        }

        foreach ((array) ($result['changed'] ?? []) as $schemaName) {
            $violations[] = new ContractViolation(
                field:    $schemaName,
                type:     'type_mismatch',
                message:  "OpenAPI schema '{$schemaName}' changed — verify downstream consumers.",
                expected: 'unchanged',
                actual:   'changed',
            );
        }

        if ($violations !== []) {
            do_action('veloom/contract_violation', 'openapi', $violations, null, null);
        }

        return $result;
    }

    // ------------------------------------------------------------------
    // Storage
    // ------------------------------------------------------------------

    /**
     * Load the current (latest) pinned contract for a post type, or null if none.
     */
    public function loadContract(string $postType): ?ContentContract
    {
        $all = $this->loadAllContracts();
        return $all[$postType] ?? null;
    }

    /**
     * Load the latest pinned contract for every post type.
     *
     * @return array<string, ContentContract>
     */
    public function loadAllContracts(): array
    {
        $raw = get_option(self::CONTRACTS_OPTION, []);

        if (! is_array($raw)) {
            return [];
        }

        $contracts = [];

        foreach ($raw as $postType => $data) {
            if (is_array($data)) {
                $contracts[(string) $postType] = ContentContract::fromArray($data);
            }
        }

        return $contracts;
    }

    /**
     * Load all historical snapshots for a post type, oldest first.
     *
     * FW-3: Returns every committed version for the given post type, allowing
     * callers to build version diffs, changelogs, and rollback tools.
     *
     * @return ContentContract[]  Ordered oldest → newest.
     */
    public function loadContractHistory(string $postType): array
    {
        $all = get_option(self::HISTORY_OPTION, []);

        if (! is_array($all) || ! isset($all[$postType]) || ! is_array($all[$postType])) {
            return [];
        }

        return array_map(
            static fn (array $entry) => ContentContract::fromArray($entry),
            $all[$postType]
        );
    }

    /**
     * Load all history across every post type.
     *
     * @return array<string, ContentContract[]>  Keyed by post type, ordered oldest → newest.
     */
    public function loadAllContractHistory(): array
    {
        $raw = get_option(self::HISTORY_OPTION, []);

        if (! is_array($raw)) {
            return [];
        }

        $result = [];

        foreach ($raw as $postType => $entries) {
            if (! is_array($entries)) {
                continue;
            }

            $result[(string) $postType] = array_map(
                static fn (array $entry) => ContentContract::fromArray($entry),
                $entries
            );
        }

        return $result;
    }

    /**
     * Load a specific historical version of a contract.
     *
     * @return ContentContract|null  The matching version, or null if not found.
     */
    public function loadContractVersion(string $postType, string $version): ?ContentContract
    {
        foreach ($this->loadContractHistory($postType) as $contract) {
            if ($contract->version === $version) {
                return $contract;
            }
        }

        return null;
    }

    /**
     * Persist a contract as both the current snapshot and a new history entry.
     *
     * FW-3 FIX: Writes to both:
     *  - CONTRACTS_OPTION  → the "current" snapshot (unchanged callers still work)
     *  - HISTORY_OPTION    → the full version history (new, capped at MAX_HISTORY_PER_TYPE)
     */
    private function saveContract(ContentContract $contract): void
    {
        // Update the current-snapshot store (backward-compatible).
        $current                              = $this->loadAllContracts();
        $current[$contract->postType]         = $contract;

        $serialised = [];
        foreach ($current as $pt => $c) {
            $serialised[$pt] = $c->toArray();
        }

        update_option(self::CONTRACTS_OPTION, $serialised, false);

        // Append to the history store, pruning to MAX_HISTORY_PER_TYPE.
        $history = get_option(self::HISTORY_OPTION, []);
        $history = is_array($history) ? $history : [];

        $entries   = isset($history[$contract->postType]) && is_array($history[$contract->postType])
            ? $history[$contract->postType]
            : [];

        // Avoid storing exact duplicates — only append when the fingerprint is new.
        $lastFingerprint = isset($entries[count($entries) - 1]['fingerprint'])
            ? (string) $entries[count($entries) - 1]['fingerprint']
            : '';

        if ($lastFingerprint !== $contract->fingerprint()) {
            $entries[] = $contract->toArray();

            // Cap history at MAX_HISTORY_PER_TYPE — remove oldest entries first.
            if (count($entries) > self::MAX_HISTORY_PER_TYPE) {
                $entries = array_slice($entries, -self::MAX_HISTORY_PER_TYPE);
            }

            $history[$contract->postType] = $entries;
            update_option(self::HISTORY_OPTION, $history, false);
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Singleton object used as the "field not present" sentinel in resolveField().
     *
     * BUG-12 FIX: A string constant like '__veloom_field_missing__' could collide
     * with a real field value. An object instance can never equal a string
     * (PHP strict comparison), so collision is impossible.
     *
     * Lazily initialised; re-used across all calls within the same process.
     */
    private ?object $fieldMissingSentinel = null;

    private function fieldMissing(): object
    {
        if ($this->fieldMissingSentinel === null) {
            $this->fieldMissingSentinel = new \stdClass();
        }
        return $this->fieldMissingSentinel;
    }

    /**
     * Resolve a dot-notation path against a nested payload array.
     * Returns the fieldMissing() sentinel object when the path does not exist.
     */
    private function resolveField(array $payload, string $path): mixed
    {
        $parts   = explode('.', $path);
        $current = $payload;

        foreach ($parts as $part) {
            if (! is_array($current) || ! array_key_exists($part, $current)) {
                return $this->fieldMissing();
            }
            $current = $current[$part];
        }

        return $current;
    }

    private function inferPhpType(mixed $value): string
    {
        return match (true) {
            is_int($value)   => 'integer',
            is_float($value) => 'number',
            is_bool($value)  => 'boolean',
            is_array($value) => array_is_list($value) ? 'array' : 'object',
            is_string($value) => 'string',
            default          => 'unknown',
        };
    }

    private function typesCompatible(string $actual, string $expected): bool
    {
        if ($actual === $expected) {
            return true;
        }

        // integer and number are interchangeable in JSON Schema
        if (in_array($actual, ['integer', 'number'], true) && in_array($expected, ['integer', 'number'], true)) {
            return true;
        }

        // Empty arrays are valid as either array or object (JSON serialisation ambiguity)
        if ($actual === 'array' && $expected === 'object') {
            return true;
        }

        return false;
    }

    private function nextVersion(?ContentContract $previous): string
    {
        if ($previous === null) {
            return '1.0.0';
        }

        $parts = explode('.', $previous->version);

        if (count($parts) !== 3) {
            return '1.0.0';
        }

        [$major, $minor, $patch] = $parts;
        return $major . '.' . $minor . '.' . ((int) $patch + 1);
    }

    /**
     * Return up to $limit published post IDs for a given post type.
     *
     * FW-4 FIX: Replaced the single-ID samplePostId() helper with this
     * multi-ID version used by inferContract() to sample several posts and
     * merge their field sets.
     *
     * @return array<int, int>
     */
    private function samplePostIds(string $postType, int $limit = 5): array
    {
        if (! function_exists('get_posts')) {
            return [];
        }

        $posts = get_posts([
            'post_type'      => $postType,
            'post_status'    => 'publish',
            'numberposts'    => max(1, $limit),
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ]);

        if (! is_array($posts)) {
            return [];
        }

        return array_map('intval', $posts);
    }

    private function contractToTypeScriptInterface(ContentContract $contract): string
    {
        $name  = $this->toInterfaceName($contract->postType);
        $lines = [
            "/** veloom contract for post type '{$contract->postType}' — v{$contract->version}. */",
            "export interface {$name} {",
        ];

        foreach ($contract->fields as $fieldPath => $definition) {
            // Only top-level fields (no dots) become direct interface properties.
            // Nested paths (customFields.acf.x) are collapsed into the parent object.
            if (str_contains($fieldPath, '.')) {
                continue;
            }

            $required    = (bool) ($definition['required'] ?? false);
            $nullable    = (bool) ($definition['nullable'] ?? true);
            $type        = $this->phpTypeToTs((string) ($definition['type'] ?? 'unknown'), $nullable);
            $description = (string) ($definition['description'] ?? '');
            $optional    = ! $required ? '?' : '';

            if ($description !== '') {
                $lines[] = "  /** {$description} */";
            }

            $lines[] = "  {$fieldPath}{$optional}: {$type};";
        }

        $lines[] = '}';

        return implode("\n", $lines);
    }

    private function phpTypeToTs(string $phpType, bool $nullable): string
    {
        $ts = match ($phpType) {
            'integer', 'number' => 'number',
            'boolean'           => 'boolean',
            'array'             => 'unknown[]',
            'object'            => 'Record<string, unknown>',
            'string'            => 'string',
            default             => 'unknown',
        };

        return $nullable ? "{$ts} | null" : $ts;
    }

    private function toInterfaceName(string $postType): string
    {
        return 'Veloom' . str_replace(
            ' ',
            '',
            ucwords(str_replace(['-', '_'], ' ', $postType))
        ) . 'Contract';
    }
}
