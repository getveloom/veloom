#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * veloom build pipeline — PHP CLI script.
 *
 * Usage:
 *   php build/build.php free    [--out=builds/veloom]         [--zip]
 *   php build/build.php premium [--out=builds/veloom-premium] [--zip]
 *
 *   --zip  After building, package the output directory into a distributable
 *          ZIP at builds/<slug>-<version>.zip. The plugin folder is the ZIP's
 *          top-level directory (required by WordPress), and <version> is read
 *          from the plugin entry file's VELOOM_VERSION constant.
 *
 * What it does for the FREE build:
 *   1. Copies all plugin source files to the output directory.
 *   2. Strips Premium-only source directories entirely.
 *   3. Removes the premium entry-point and replaces it with the free one.
 *   4. Runs `composer install --no-dev --optimize-autoloader` in the output dir.
 *   5. Removes dev artifacts (.git, tests/, phpunit.xml.dist, etc.).
 *   6. Writes a sanitized composer.json (no proprietary fields).
 *
 * What it does for the PREMIUM build:
 *   1. Copies all plugin source files to the output directory.
 *   2. Includes ALL source directories.
 *   3. Runs `composer install --no-dev --optimize-autoloader`.
 *   4. Removes dev artifacts.
 *
 * Premium-only directories stripped from the FREE build:
 *   src/CDN/
 *   src/GraphQL/
 *   src/License/
 *   src/Observability/
 *   src/Content/          (ContentRelationshipGraph, ContentDiffEngine,
 *                          SchemaDriftDetector, PostTypeRegistrar,
 *                          BlockPatternLibrary — kept as stubs NOT stripped,
 *                          except the full classes above)
 *   src/Realtime/RedisPubSubBackend.php
 *   src/Media/ImageTransformer.php
 *   src/Media/BlurhashGenerator.php
 *   src/Media/SrcsetGenerator.php
 *   src/Media/VideoMetadataExtractor.php
 *   src/Media/SvgSanitizer.php
 *   src/Media/CdnUrlRewriter.php
 *   src/SDK/ZodSchemaGenerator.php
 *   src/SDK/ReactHooksGenerator.php
 *   src/SDK/NextjsIntegrationGenerator.php
 *   src/SDK/NuxtModuleGenerator.php
 *   src/SDK/AstroIntegrationGenerator.php
 *   src/SDK/NpmSdkPublisher.php
 *   src/SDK/BlockPreviewRenderer.php
 *   src/Auth/AuditLog.php
 *   src/Auth/IpAccessControl.php
 *   src/Auth/JwtAuthenticator.php
 *   src/Auth/MultiTenantManager.php
 *   src/Auth/TokenScopeValidator.php
 *   src/Cache/Adapters/RedisCacheAdapter.php
 *   src/Cache/Adapters/MemcachedCacheAdapter.php
 *   src/Fields/MetaBoxProvider.php
 *   src/Fields/Cmb2Provider.php
 *   src/Fields/CarbonFieldsProvider.php
 *   src/Fields/PodsFieldProvider.php
 *   src/Fields/FieldmanagerFieldProvider.php
 *   src/SEO/Providers/RankMathSeoProvider.php
 *   src/SEO/Providers/AioSeoProvider.php
 *   src/SEO/Providers/SeoPressSeoProvider.php
 *   src/Multilingual/
 *   src/BootstrapPremium.php
 *   veloom-premium.php
 *   build/
 */

// ---------------------------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------------------------

$edition = $argv[1] ?? null;

if (! in_array($edition, ['free', 'premium'], true)) {
    fwrite(STDERR, "Usage: php build/build.php <free|premium> [--out=<dir>] [--zip]\n");
    exit(1);
}

$outDir  = null;
$makeZip = false;
foreach (array_slice($argv, 2) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $outDir = trim(substr($arg, 6));
    } elseif ($arg === '--zip') {
        $makeZip = true;
    }
}

$root    = dirname(__DIR__);
$outDir  = $outDir ?? ($root . '/builds/veloom' . ($edition === 'premium' ? '-premium' : ''));
$outDir  = rtrim($outDir, '/');

echo "[veloom build] Edition  : {$edition}\n";
echo "[veloom build] Source   : {$root}\n";
echo "[veloom build] Output   : {$outDir}\n\n";

// ---------------------------------------------------------------------------
// Premium-only paths to strip when building Free
// ---------------------------------------------------------------------------

const PREMIUM_PATHS = [
    // Full directories
    'src/GraphQL',
    'src/License',
    'src/Observability',
    // CDN — strip Premium providers + purge manager, but KEEP CdnHeaderMiddleware
    // (FIX B5-1: it is a Free-tier Surrogate-Key header setter used by
    // RestPerformanceManager and depends only on SettingsRepository).
    'src/CDN/CdnPurgeManager.php',
    'src/CDN/CdnProviderInterface.php',
    'src/CDN/Providers',
    // Multilingual — strip Premium providers, but KEEP the registry + contract
    // (FIX B5-2: BootstrapFree instantiates an empty MultilingualProviderRegistry
    // and PostTransformer/PageTransformer type-hint it; the registry itself is
    // Free infrastructure. Only the WPML/Polylang providers are Premium.)
    'src/Multilingual/Providers',
    // Premium-only files
    'src/BootstrapPremium.php',
    'veloom-premium.php',
    // NOTE: the vendored Freemius SDK (`freemius/`) and `src/Freemius/` are
    // intentionally NOT stripped — the SDK ships in BOTH editions. In Free it
    // runs in freemium mode (opt-in analytics + upgrade prompts, no paid
    // features), which is WordPress.org-compliant. See docs/guides/RELEASING.md.
    // Auth — premium additions
    'src/Auth/AuditLog.php',
    'src/Auth/IpAccessControl.php',
    'src/Auth/JwtAuthenticator.php',
    'src/Auth/MultiTenantManager.php',
    'src/Auth/TokenScopeValidator.php',
    // Cache — advanced adapters
    'src/Cache/Adapters/RedisCacheAdapter.php',
    'src/Cache/Adapters/MemcachedCacheAdapter.php',
    // Fields — premium providers
    'src/Fields/MetaBoxProvider.php',
    'src/Fields/Cmb2Provider.php',
    'src/Fields/CarbonFieldsProvider.php',
    'src/Fields/PodsFieldProvider.php',
    'src/Fields/FieldmanagerFieldProvider.php',
    // SEO — premium providers
    'src/SEO/Providers/RankMathSeoProvider.php',
    'src/SEO/Providers/AioSeoProvider.php',
    'src/SEO/Providers/SeoPressSeoProvider.php',
    // Media — optimization API
    'src/Media/ImageTransformer.php',
    'src/Media/BlurhashGenerator.php',
    'src/Media/SrcsetGenerator.php',
    'src/Media/VideoMetadataExtractor.php',
    'src/Media/SvgSanitizer.php',
    'src/Media/CdnUrlRewriter.php',
    'src/Media/MediaTransformRequest.php',
    // Realtime — Redis backend
    'src/Realtime/RedisPubSubBackend.php',
    // Edge delivery layer (Phase 28) — Premium-only
    'src/Edge',
    'src/API/Controllers/EdgeController.php',
    // Omnichannel delivery layer (Phase 29) — Premium-only
    'src/Omnichannel',
    'src/API/Controllers/OmnichannelController.php',
    // SDK — premium generators
    'src/SDK/ZodSchemaGenerator.php',
    'src/SDK/ReactHooksGenerator.php',
    'src/SDK/NextjsIntegrationGenerator.php',
    'src/SDK/NuxtModuleGenerator.php',
    'src/SDK/AstroIntegrationGenerator.php',
    'src/SDK/NpmSdkPublisher.php',
    'src/SDK/BlockPreviewRenderer.php',
    // Content modeling — premium features
    'src/Content/ContentRelationshipGraph.php',
    'src/Content/ContentDiffEngine.php',
    'src/Content/SchemaDriftDetector.php',
    'src/Content/PostTypeRegistrar.php',
    'src/Content/BlockPatternLibrary.php',
    // Premium controllers
    'src/API/Controllers/ContentModelingController.php',
    'src/API/Controllers/GraphQLController.php',
    'src/API/Controllers/MediaOptimizationController.php',
    'src/API/Controllers/ObservabilityController.php',
    'src/API/Controllers/RealtimeController.php',
    'src/API/Controllers/SdkEcosystemController.php',
    // Premium-only directories not gated in earlier versions (FIX F-8)
    'src/Deployment',
    'src/Developer',
    'src/Editorial',
    'src/Extensions',
    'src/Studio',
    'src/Syndication',
    'src/AI',
    // Premium-only controllers for the above directories
    'src/API/Controllers/AiContentController.php',
    'src/API/Controllers/CollaborativeCommentController.php',
    'src/API/Controllers/ContentApprovalController.php',
    'src/API/Controllers/ContractsController.php',
    'src/API/Controllers/DeploymentController.php',
    'src/API/Controllers/DeveloperPortalController.php',
    'src/API/Controllers/EditorialStateController.php',
    'src/API/Controllers/ExtensionRegistryController.php',
    'src/API/Controllers/ScheduledContentController.php',
    'src/API/Controllers/SemanticSearchController.php',
    'src/API/Controllers/StudioController.php',
    'src/API/Controllers/SyndicationController.php',
    // Premium-only other files
    'src/Contracts/ContentContractEngine.php',
    'src/Contracts/ContentContract.php',
    'src/Contracts/ContractViolation.php',
    'src/Contracts/TypedContentRouter.php',
    'src/Settings/LicenseSettingsPage.php',
];

// Always excluded from all builds.
// The distributed plugin ships user-facing docs via readme.txt + README.md only.
// Everything under docs/ is maintainer/developer material (architecture notes,
// the release process, the Premium backlog, the wp-config guide) and must not
// end up in the public WordPress.org package. Dev tooling configs are excluded too.
const ALWAYS_EXCLUDE = [
    '.git',
    '.github',
    'tests',
    'builds',
    'build',
    'docs',
    // The committed vendor/ tree carries dev dependencies (PHPUnit, Mockery,
    // PHP_CodeSniffer, etc.). Never ship it. Step 6 runs a fresh
    // `composer install --no-dev` in the output dir to produce a clean,
    // production-only vendor/ from scratch.
    'vendor',
    '.DS_Store',
    'phpunit.xml.dist',
    'phpcs.xml.dist',
    '.phpunit.result.cache',
    'ROADMAP.md',
    // The internal Keep-a-Changelog file carries class-level implementation and
    // Premium internals; the distributed package ships the user-facing changelog
    // inside readme.txt (which is what WordPress.org renders) instead.
    'CHANGELOG.md',
    'composer.lock',
    '.gitignore',
    // The proprietary Premium licence must never ship in the GPLv2 Free package.
    'LICENSE-PREMIUM',
];

// ---------------------------------------------------------------------------
// Helper functions
// ---------------------------------------------------------------------------

function rrmdir(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getRealPath()) : unlink($item->getRealPath());
    }
    rmdir($dir);
}

function rcopy(string $src, string $dst, array $excludeRel = []): void
{
    if (! is_dir($dst)) {
        mkdir($dst, 0755, true);
    }

    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iter as $item) {
        $rel = str_replace($src . DIRECTORY_SEPARATOR, '', $item->getRealPath());
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);

        // Check exclusions.
        $skip = false;
        foreach ($excludeRel as $excl) {
            $excl = trim($excl, '/');
            if ($rel === $excl || str_starts_with($rel, $excl . '/') || basename($rel) === $excl) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }

        $target = $dst . DIRECTORY_SEPARATOR . $rel;
        if ($item->isDir()) {
            if (! is_dir($target)) {
                mkdir($target, 0755, true);
            }
        } else {
            copy($item->getRealPath(), $target);
        }
    }
}

// ---------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------

// 1. Clean output directory.
if (is_dir($outDir)) {
    echo "[veloom build] Cleaning existing output directory...\n";
    rrmdir($outDir);
}
mkdir($outDir, 0755, true);

// 2. Determine exclusions.
$excludes = ALWAYS_EXCLUDE;

if ($edition === 'free') {
    $excludes = array_merge($excludes, PREMIUM_PATHS);
    // Also exclude the original Bootstrap.php (we use BootstrapFree/Premium instead).
    $excludes[] = 'src/Bootstrap.php';
}

// 3. Copy source tree.
echo "[veloom build] Copying source files...\n";
rcopy($root, $outDir, $excludes);

// 4. For Free: rename entry point to veloom.php (WP.org slug).
if ($edition === 'free') {
    $freeEntry    = $outDir . '/veloom-free.php';
    $canonicalEntry = $outDir . '/veloom.php';
    if (file_exists($freeEntry)) {
        rename($freeEntry, $canonicalEntry);
        echo "[veloom build] Renamed veloom-free.php -> veloom.php\n";
    }
} else {
    // For Premium: rename premium entry point to veloom.php.
    $premiumEntry   = $outDir . '/veloom-premium.php';
    $canonicalEntry = $outDir . '/veloom.php';
    if (file_exists($premiumEntry)) {
        rename($premiumEntry, $canonicalEntry);
        // Remove free entry from premium build.
        @unlink($outDir . '/veloom-free.php');
        echo "[veloom build] Renamed veloom-premium.php -> veloom.php\n";
    }
}

// 5. Write edition-specific composer.json.
echo "[veloom build] Writing composer.json...\n";
writeComposerJson($outDir, $edition);

// 6. Run composer install.
echo "[veloom build] Running composer install...\n";
$composerCmd = 'composer install --no-dev --optimize-autoloader --no-interaction 2>&1';
$composerOut = shell_exec('cd ' . escapeshellarg($outDir) . ' && ' . $composerCmd);
echo $composerOut . "\n";

// 7. Remove leftover composer artifacts.
@unlink($outDir . '/composer.lock');

echo "[veloom build] Done! Output: {$outDir}\n";

// 8. Optionally package the build into a distributable ZIP.
if ($makeZip) {
    $zipPath = makeZip($outDir, $edition);
    echo "[veloom build] Zipped: {$zipPath}\n";
}

// ---------------------------------------------------------------------------
// Writer helpers
// ---------------------------------------------------------------------------

function writeComposerJson(string $outDir, string $edition): void
{
    if ($edition === 'free') {
        $data = [
            'name'        => 'veloom/veloom',
            'description' => 'The headless WordPress connector — structured JSON APIs, block transformer, OpenAPI, and TypeScript SDK.',
            'type'        => 'wordpress-plugin',
            'license'     => 'GPL-2.0-or-later',
            'require'     => ['php' => '^8.2', 'psr/container' => '^2.0'],
            'autoload'    => ['psr-4' => ['Veloom\\' => 'src/']],
            'config'      => ['sort-packages' => true, 'optimize-autoloader' => true],
        ];
    } else {
        $data = [
            'name'        => 'veloom/veloom-premium',
            'description' => 'veloom Premium — enterprise headless WordPress connector.',
            'type'        => 'wordpress-plugin',
            'license'     => 'proprietary',
            'require'     => ['php' => '^8.2', 'psr/container' => '^2.0'],
            'autoload'    => ['psr-4' => ['Veloom\\' => 'src/']],
            'config'      => ['sort-packages' => true, 'optimize-autoloader' => true],
        ];
    }

    file_put_contents(
        $outDir . '/composer.json',
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
    );
}

/**
 * Package a built output directory into a distributable ZIP.
 *
 * The plugin folder is the ZIP's top-level directory (WordPress installs the
 * folder, not loose files). The ZIP is written next to the build output as
 * builds/<slug>-<version>.zip, where <slug> is the folder name (veloom /
 * veloom-premium) and <version> is read from the built entry file's
 * VELOOM_VERSION constant. Returns the absolute path to the ZIP.
 */
function makeZip(string $outDir, string $edition): string
{
    $slug    = basename($outDir);                 // veloom | veloom-premium
    $parent  = dirname($outDir);                  // builds/
    $version = readBuiltVersion($outDir . '/veloom.php');
    $zipPath = $parent . '/' . $slug . '-' . $version . '.zip';

    if (! class_exists(\ZipArchive::class)) {
        // Fallback to the system `zip` binary (folder as top-level entry).
        @unlink($zipPath);
        $cmd = 'cd ' . escapeshellarg($parent) . ' && zip -rqX '
            . escapeshellarg(basename($zipPath)) . ' ' . escapeshellarg($slug);
        shell_exec($cmd);

        return $zipPath;
    }

    @unlink($zipPath);
    $zip = new \ZipArchive();
    if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        fwrite(STDERR, "[veloom build] ERROR: could not create {$zipPath}\n");
        exit(1);
    }

    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($outDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($iter as $item) {
        $rel = str_replace($outDir . DIRECTORY_SEPARATOR, '', $item->getRealPath());
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
        $entry = $slug . '/' . $rel;             // top-level plugin folder

        if ($item->isDir()) {
            $zip->addEmptyDir($entry);
        } else {
            $zip->addFile($item->getRealPath(), $entry);
        }
    }

    $zip->close();

    return $zipPath;
}

/**
 * Read the VELOOM_VERSION define from a built entry file. Falls back to
 * "0.0.0" if it cannot be found, so packaging never hard-fails the build.
 */
function readBuiltVersion(string $entryFile): string
{
    if (! is_readable($entryFile)) {
        return '0.0.0';
    }

    $contents = (string) file_get_contents($entryFile);
    if (preg_match('/define\(\s*[\'"]VELOOM_VERSION[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]/', $contents, $m) === 1) {
        return $m[1];
    }

    return '0.0.0';
}
