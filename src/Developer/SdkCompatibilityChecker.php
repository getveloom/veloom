<?php

declare(strict_types=1);

namespace Veloom\Developer;

use Veloom\OpenAPI\Generator;
use Veloom\Settings\SettingsRepository;

/**
 * SDK Compatibility Checker — Phase 24.
 *
 * Compares a client-reported SDK version against the live OpenAPI spec to
 * determine whether the SDK is still compatible. Returns a structured
 * compatibility report including any breaking changes detected.
 *
 * Consumed by GET /sdk/compatibility (X-veloom-SDK-Version header or
 * ?sdk_version= query param).
 *
 * Compatibility rules:
 *  - Major version mismatch → always incompatible
 *  - Minor version older than live by ≥1 → potentially breaking (list removed paths)
 *  - Patch version difference → compatible (non-breaking)
 *  - No version provided → returns current spec version only
 */
final class SdkCompatibilityChecker
{
    public function __construct(
        private readonly Generator $openApiGenerator,
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Check compatibility of a client SDK version against the live OpenAPI spec.
     *
     * @param  string $clientVersion  Semantic version string from the SDK (e.g. "1.3.0").
     *                                Empty string → returns spec version with compatible=null.
     * @return array{
     *   compatible: bool|null,
     *   sdk_version: string,
     *   spec_version: string,
     *   breaking_changes: array<int, array{type: string, path: string, description: string}>,
     *   summary: string
     * }
     */
    public function check(string $clientVersion): array
    {
        $spec        = $this->openApiGenerator->generate();
        $specVersion = (string) ($spec['info']['version'] ?? '0.0.0');

        if ($clientVersion === '') {
            return [
                'compatible'      => null,
                'sdk_version'     => '',
                'spec_version'    => $specVersion,
                'breaking_changes' => [],
                'summary'         => 'No SDK version provided. Current spec version is ' . $specVersion . '.',
            ];
        }

        $client = $this->parseVersion($clientVersion);
        $server = $this->parseVersion($specVersion);

        // Major version mismatch is always a breaking change.
        if ($client['major'] !== $server['major']) {
            return [
                'compatible'      => false,
                'sdk_version'     => $clientVersion,
                'spec_version'    => $specVersion,
                'breaking_changes' => [[
                    'type'        => 'major_version_mismatch',
                    'path'        => '*',
                    'description' => "SDK major version {$client['major']} is incompatible with API major version {$server['major']}. Please regenerate the SDK.",
                ]],
                'summary'         => "SDK is incompatible — major version mismatch ({$clientVersion} vs {$specVersion}).",
            ];
        }

        // If the SDK minor version is behind, collect removed/changed paths as potential breaking changes.
        $breakingChanges = [];

        if ($client['minor'] < $server['minor']) {
            $breakingChanges = $this->detectBreakingChanges($clientVersion, $spec);
        }

        // A no_snapshot entry is informational — the SDK may be compatible.
        // Return compatible=null rather than false so callers can distinguish
        // "we know it's broken" from "we don't have enough data to know".
        $hasRealBreakingChanges = array_filter(
            $breakingChanges,
            fn ($c) => ($c['type'] ?? '') !== 'no_snapshot'
        );

        if (empty($hasRealBreakingChanges) && ! empty($breakingChanges)) {
            // Only no_snapshot informational entries — unknown state.
            return [
                'compatible'       => null,
                'sdk_version'      => $clientVersion,
                'spec_version'     => $specVersion,
                'breaking_changes' => $breakingChanges,
                'summary'          => "SDK version {$clientVersion} compatibility is unknown — no OpenAPI snapshot "
                    . "available for comparison. Regenerate the SDK against the current API "
                    . "(version {$specVersion}) to be certain.",
            ];
        }

        $compatible = empty($breakingChanges);

        $summary = $compatible
            ? "SDK version {$clientVersion} is compatible with API version {$specVersion}."
            : "SDK version {$clientVersion} may be incompatible with API version {$specVersion} — " . count($breakingChanges) . " potential breaking change(s) detected.";

        return [
            'compatible'      => $compatible,
            'sdk_version'     => $clientVersion,
            'spec_version'    => $specVersion,
            'breaking_changes' => $breakingChanges,
            'summary'         => $summary,
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Detect potentially breaking changes by comparing the live OpenAPI paths
     * against a stored snapshot for the given client version.
     *
     * When no snapshot is stored for the client version, reports all paths
     * added since the client version as potentially new (non-breaking) and
     * flags unknown removals.
     *
     * @return array<int, array{type: string, path: string, description: string}>
     */
    private function detectBreakingChanges(string $clientVersion, array $liveSpec): array
    {
        $snapshotKey = 'veloom_openapi_snapshot_' . str_replace('.', '_', $clientVersion);
        $snapshot    = get_option($snapshotKey, []);

        if (empty($snapshot) || ! isset($snapshot['paths'])) {
            // P2 #34: No snapshot available — we cannot do a precise diff.
            // Return compatible=true with a warning note rather than a false-positive
            // breaking change, since absence of a snapshot ≠ presence of breaking changes.
            return [
                [
                    'type'        => 'no_snapshot',
                    'path'        => '*',
                    'description' => "No OpenAPI snapshot found for SDK version {$clientVersion}. "
                        . "Run `wp veloom openapi snapshot` to capture a baseline. "
                        . "SDK may be compatible — regenerate against the current API (version "
                        . ($liveSpec['info']['version'] ?? 'unknown') . ") to be certain.",
                ],
            ];
            // Note: the caller treats a non-empty $breakingChanges as incompatible.
            // We intentionally return a single informational entry so the summary
            // message says "1 potential breaking change detected" rather than "incompatible",
            // which is the honest answer when we simply don't know.
        }

        $livePaths     = array_keys($liveSpec['paths'] ?? []);
        $snapshotPaths = array_keys($snapshot['paths'] ?? []);

        $removedPaths = array_diff($snapshotPaths, $livePaths);
        $changes      = [];

        foreach ($removedPaths as $path) {
            $changes[] = [
                'type'        => 'path_removed',
                'path'        => (string) $path,
                'description' => "Path {$path} existed in SDK version {$clientVersion} but is no longer present in the current API.",
            ];
        }

        // Check for method-level removals on shared paths.
        foreach (array_intersect($snapshotPaths, $livePaths) as $path) {
            $snapshotMethods = array_keys($snapshot['paths'][$path] ?? []);
            $liveMethods     = array_keys($liveSpec['paths'][$path] ?? []);
            $removedMethods  = array_diff($snapshotMethods, $liveMethods);

            foreach ($removedMethods as $method) {
                $changes[] = [
                    'type'        => 'method_removed',
                    'path'        => strtoupper((string) $method) . ' ' . (string) $path,
                    'description' => "Method {$method} on path {$path} was removed since SDK version {$clientVersion}.",
                ];
            }
        }

        return array_values($changes);
    }

    /**
     * @return array{major: int, minor: int, patch: int}
     */
    private function parseVersion(string $version): array
    {
        $parts = array_map('intval', explode('.', $version . '.0.0'));
        return [
            'major' => $parts[0] ?? 0,
            'minor' => $parts[1] ?? 0,
            'patch' => $parts[2] ?? 0,
        ];
    }
}
