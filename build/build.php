#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * veloom build pipeline — PHP CLI script.
 *
 * veloom is fully open-source (GPL-3.0-or-later). This script builds the
 * single distributable ZIP for submission to WordPress.org.
 *
 * Usage:
 *   php build/build.php [--out=builds/veloom] [--zip]
 *
 *   --zip  After building, package the output directory into a distributable
 *          ZIP at builds/veloom-<version>.zip. The plugin folder is the ZIP's
 *          top-level directory (required by WordPress), and <version> is read
 *          from veloom.php's VELOOM_VERSION constant.
 *
 * Steps:
 *   1. Copy the source tree (minus ALWAYS_EXCLUDE + legacy src/Bootstrap.php).
 *   2. Keep the single veloom.php entry.
 *   3. Run `composer install --no-dev --optimize-autoloader` in the output dir.
 *   4. Remove dev artifacts.
 */

$outDir  = null;
$makeZip = false;
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $outDir = trim(substr($arg, 6));
    } elseif ($arg === '--zip') {
        $makeZip = true;
    }
}

$root   = dirname(__DIR__);
$outDir = $outDir ?? ($root . '/builds/veloom');
$outDir = rtrim($outDir, '/');

echo "[veloom build] Source   : {$root}\n";
echo "[veloom build] Output   : {$outDir}\n\n";

// Always excluded from the distribution package.
const ALWAYS_EXCLUDE = [
    // Version control / IDE / agent artefacts
    '.git',
    '.github',
    '.kiro',
    '.agents',
    // Dev tooling
    'tests',
    'builds',
    'build',
    'docs',
    // Vendor tree is rebuilt fresh by composer install in the output dir.
    // Individual vendor dev files (READMEs, .gitignores) are cleaned below.
    'vendor',
    '.DS_Store',
    'phpunit.xml.dist',
    'phpcs.xml.dist',
    '.phpunit.result.cache',
    'phpstan-bootstrap.php',
    'phpstan.neon.dist',
    'phpstan.neon',
    '.gitignore',
    // Developer / repo meta docs — not needed by end users
    'ROADMAP.md',
    'CHANGELOG.md',
    'CONTRIBUTING.md',
    'CODE_OF_CONDUCT.md',
    'SECURITY.md',
    'README.md',
    'composer.lock',
    // Node config — not needed at PHP runtime
    'package.json',
    // TypeScript source files — not PHP runtime files
    'src/Webhooks/veloom-webhook-verifier.ts',
    // Brand / source assets not served by WordPress.org
    // (WP.org reads icon/banner/screenshot from the SVN assets/ dir, not trunk/)
    'assets/rounded',
    'assets/squared',
    'assets/transparent',
    'assets/veloom_banner.svg',
];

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

function readBuiltVersion(string $entryFile): string
{
    if (! file_exists($entryFile)) {
        return '0.0.0';
    }
    $content = file_get_contents($entryFile);
    if ($content === false) {
        return '0.0.0';
    }
    if (preg_match("/define\('VELOOM_VERSION',\s*'([^']+)'/", $content, $m)) {
        return $m[1];
    }
    return '0.0.0';
}

// 1. Clean output directory.
if (is_dir($outDir)) {
    echo "[veloom build] Cleaning existing output directory...\n";
    rrmdir($outDir);
}
mkdir($outDir, 0755, true);

// 2. Exclude legacy monolith Bootstrap.php.
$excludes = array_merge(ALWAYS_EXCLUDE, ['src/Bootstrap.php']);

// 3. Copy source tree.
echo "[veloom build] Copying source files...\n";
rcopy($root, $outDir, $excludes);

// 4. Verify entry file.
if (! file_exists($outDir . '/veloom.php')) {
    fwrite(STDERR, "[veloom build] ERROR: veloom.php entry file missing from build output\n");
    exit(1);
}
echo "[veloom build] Entry point: veloom.php\n";

// 5. Write composer.json.
echo "[veloom build] Writing composer.json...\n";
$composerData = [
    'name'        => 'veloom/veloom',
    'description' => 'The headless WordPress connector — structured JSON APIs, block transformer, OpenAPI, and TypeScript SDK.',
    'type'        => 'wordpress-plugin',
    'license'     => 'GPL-3.0-or-later',
    'require'     => ['php' => '^8.3', 'psr/container' => '^2.0'],
    'autoload'    => ['psr-4' => ['Veloom\\' => 'src/']],
    'config'      => ['sort-packages' => true, 'optimize-autoloader' => true],
];
file_put_contents(
    $outDir . '/composer.json',
    json_encode($composerData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
);

// 6. Run composer install.
echo "[veloom build] Running composer install...\n";
$composerOut = shell_exec('cd ' . escapeshellarg($outDir) . ' && composer install --no-dev --optimize-autoloader --no-interaction 2>&1');
echo $composerOut . "\n";

// 7. Remove leftover composer artifacts and vendor dev files.
@unlink($outDir . '/composer.lock');

// Strip dev files from vendored packages that WordPress.org does not want.
$vendorDir = $outDir . '/vendor';
if (is_dir($vendorDir)) {
    $vendorIter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($vendorDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    $stripNames = ['.gitignore', 'README.md', 'readme.md', 'CHANGELOG.md', 'composer.json', '.DS_Store'];
    foreach ($vendorIter as $item) {
        if ($item->isFile() && in_array($item->getFilename(), $stripNames, true)) {
            @unlink($item->getRealPath());
        }
    }
}

echo "[veloom build] Done! Output: {$outDir}\n";

// 8. Optionally package into a ZIP.
if ($makeZip) {
    $version = readBuiltVersion($outDir . '/veloom.php');
    $zipPath = dirname($outDir) . '/veloom-' . $version . '.zip';
    @unlink($zipPath);

    if (class_exists(\ZipArchive::class)) {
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
            $rel       = str_replace($outDir . DIRECTORY_SEPARATOR, '', $item->getRealPath());
            $entryName = 'veloom/' . str_replace(DIRECTORY_SEPARATOR, '/', $rel);
            if ($item->isDir()) {
                $zip->addEmptyDir($entryName);
            } else {
                $zip->addFile($item->getRealPath(), $entryName);
            }
        }
        $zip->close();
    } else {
        shell_exec('cd ' . escapeshellarg(dirname($outDir)) . ' && zip -rqX ' . escapeshellarg(basename($zipPath)) . ' veloom');
    }
    echo "[veloom build] Zipped: {$zipPath}\n";
}
