<?php

declare(strict_types=1);

/**
 * Stripped-free build smoke test.
 *
 * Freemius' single-package model generates the FREE plugin by REMOVING the
 * premium paths (listed in the entry file's @fs_premium_only directive, which
 * mirrors build/build.php PREMIUM_PATHS) from the uploaded full-source zip.
 *
 * The normal PHPUnit suite runs against the FULL source, so it can never catch
 * a fatal that only occurs once premium files are gone (e.g. a free-shipped
 * class whose `use`/type-hint resolves a now-missing premium class at load
 * time). This harness reproduces the generated free build and load-tests it:
 *
 *   1. Copy src/ + entry + composer.json to a temp dir, MINUS the premium paths.
 *   2. `composer dump-autoload` in the temp dir (fresh PSR-4 map, no stale
 *      classmap entries pointing at removed files).
 *   3. Load the WP stubs + the stripped autoloader, define the FREE plugin
 *      constants, and boot BootstrapFree.
 *   4. Force REST route registration + eagerly resolve every free service so a
 *      missing-class fatal surfaces here instead of on a customer's site.
 *
 * Exit code 0 = the generated free build boots cleanly. Non-zero = it would
 * fatal in production. Run via `composer smoke:free`.
 */

// ---------------------------------------------------------------------------
// Locate paths.
// ---------------------------------------------------------------------------
$root = dirname(__DIR__);

// ---------------------------------------------------------------------------
// PREMIUM PHASE (invoked as a subprocess with --premium). Boots the FULL
// (non-stripped) source as the premium package and asserts no fatal. Runs in
// its own process so its loaded classes/constants don't collide with the free
// phase. The vendored Freemius SDK is short-circuited via an fs_dynamic_init
// stub so we test veloom's premium boot path, not the third-party SDK.
// ---------------------------------------------------------------------------
if (in_array('--premium', $argv, true)) {
    require $root . '/tests/Stubs/wordpress.php';
    require $root . '/vendor/autoload.php';

    if (! function_exists('fs_dynamic_init')) {
        function fs_dynamic_init(array $args): object
        {
            unset($args);
            return new class {
                public function __call($name, $a)
                {
                    unset($name, $a);
                    return false;
                }
            };
        }
    }

    global $wpdb;
    if (! isset($wpdb)) {
        $wpdb = new wpdb();
    }

    try {
        require $root . '/veloom.php';

        if (! defined('VELOOM_EDITION') || VELOOM_EDITION !== 'premium') {
            fwrite(STDERR, "SMOKE FAIL (premium): edition is not premium in full source\n");
            exit(1);
        }

        do_action('plugins_loaded');
        do_action('init');
        do_action('rest_api_init');
        do_action('admin_menu');
    } catch (\Throwable $e) {
        fwrite(STDERR, 'SMOKE FAIL (premium): ' . get_class($e) . ': ' . $e->getMessage()
            . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n");
        exit(1);
    }

    echo "[smoke] PASS (premium): full-source premium package boots cleanly (edition=premium).\n";
    exit(0);
}

// ---------------------------------------------------------------------------
// Source the authoritative premium-path list from build/build.php without
// executing the build (it reads $argv and exits). We include it in a scope
// that defines the PREMIUM_PATHS constant only.
// ---------------------------------------------------------------------------
$buildSrc = (string) file_get_contents($root . '/build/build.php');
if (! preg_match('/const PREMIUM_PATHS = \[(.*?)\];/s', $buildSrc, $m)) {
    fwrite(STDERR, "SMOKE FAIL: could not locate PREMIUM_PATHS in build/build.php\n");
    exit(1);
}
// Evaluate just the array literal.
$premiumPaths = eval('return [' . $m[1] . '];');
if (! is_array($premiumPaths) || $premiumPaths === []) {
    fwrite(STDERR, "SMOKE FAIL: PREMIUM_PATHS parsed empty\n");
    exit(1);
}
// The Free build also drops the legacy monolith Bootstrap and the premium entry.
$stripPaths = array_merge($premiumPaths, ['src/Bootstrap.php']);

echo "[smoke] premium paths to strip: " . count($stripPaths) . "\n";

// ---------------------------------------------------------------------------
// Build a stripped copy of the plugin in a temp dir.
// ---------------------------------------------------------------------------
$tmp = sys_get_temp_dir() . '/veloom-smoke-' . bin2hex(random_bytes(4));
mkdir($tmp, 0755, true);

register_shutdown_function(static function () use ($tmp): void {
    // Best-effort cleanup.
    $rii = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($rii as $f) {
        $f->isDir() ? @rmdir($f->getRealPath()) : @unlink($f->getRealPath());
    }
    @rmdir($tmp);
});

/** Normalise a relative path for comparison. */
$isStripped = static function (string $rel) use ($stripPaths): bool {
    $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
    foreach ($stripPaths as $p) {
        $p = trim($p, '/');
        if ($rel === $p || str_starts_with($rel, $p . '/')) {
            return true;
        }
    }
    return false;
};

// Copy src/ — skipping premium paths.
$copyRoots = ['src'];
foreach ($copyRoots as $dir) {
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iter as $item) {
        $rel = str_replace($root . DIRECTORY_SEPARATOR, '', $item->getRealPath());
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
        if ($isStripped($rel)) {
            continue;
        }
        $target = $tmp . '/' . $rel;
        if ($item->isDir()) {
            @mkdir($target, 0755, true);
        } else {
            @mkdir(dirname($target), 0755, true);
            copy($item->getRealPath(), $target);
        }
    }
}

// Copy the single canonical entry file (veloom.php) — this is what Freemius
// ships. The @fs_premium_only header stays; the free package keeps the file
// but with the listed premium paths removed from disk, so the entry's runtime
// premium sentinel (is_readable src/BootstrapPremium.php) resolves to false.
copy($root . '/veloom.php', $tmp . '/veloom.php');

// Minimal composer.json with the same PSR-4 map + prod deps the free build
// ships (psr/container is a runtime dependency, so it must be installed for the
// stripped copy to mirror the real generated free build).
file_put_contents($tmp . '/composer.json', json_encode([
    'name'     => 'veloom/veloom-smoke',
    'type'     => 'wordpress-plugin',
    'require'  => ['php' => '^8.2', 'psr/container' => '^2.0'],
    'autoload' => ['psr-4' => ['Veloom\\' => 'src/']],
    'config'   => ['optimize-autoloader' => true],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo "[smoke] stripped copy at: {$tmp}\n";

// ---------------------------------------------------------------------------
// Install prod deps + generate an optimized autoloader in the stripped copy.
// --optimize builds a classmap; because premium files are gone, none of their
// entries exist, which is exactly the generated-free-build condition we test.
// ---------------------------------------------------------------------------
$dump = shell_exec('cd ' . escapeshellarg($tmp) . ' && composer install --no-dev --optimize-autoloader --no-interaction 2>&1');
echo "[smoke] composer install: " . trim((string) $dump) . "\n";
if (! is_file($tmp . '/vendor/autoload.php')) {
    fwrite(STDERR, "SMOKE FAIL: autoloader not generated in stripped copy\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Assert no premium file survived the strip (would mean an IP leak).
// ---------------------------------------------------------------------------
foreach (['src/License/LicenseManager.php', 'src/Auth/JwtAuthenticator.php', 'src/GraphQL', 'src/Edge', 'src/Omnichannel', 'src/BootstrapPremium.php'] as $mustBeGone) {
    if (file_exists($tmp . '/' . $mustBeGone)) {
        fwrite(STDERR, "SMOKE FAIL: premium path leaked into free build: {$mustBeGone}\n");
        exit(1);
    }
}
echo "[smoke] premium strip verified (no premium paths present)\n";

// ---------------------------------------------------------------------------
// Boot the WP stubs, define FREE plugin constants, load the stripped
// autoloader, and boot BootstrapFree. Any missing-class fatal aborts here.
// ---------------------------------------------------------------------------
require_once $root . '/tests/Stubs/wordpress.php';

global $wpdb;
if (! isset($wpdb)) {
    $wpdb = new wpdb();
}

$errors = [];

// ---------------------------------------------------------------------------
// Load the REAL single entry file (veloom.php) from the stripped copy. Because
// src/BootstrapPremium.php was stripped, the entry's premium sentinel
// (VELOOM_PREMIUM_LOADED) must resolve to false and only the Free path runs.
// The entry file defines VELOOM_* constants and requires vendor/autoload.php
// itself, so we do NOT pre-require the autoloader here.
// ---------------------------------------------------------------------------
echo "[smoke] loading stripped entry veloom.php...\n";

try {
    require $tmp . '/veloom.php';
} catch (\Throwable $e) {
    $errors[] = 'ENTRY veloom.php -> ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
}

// Assert the free package detected itself as free (premium sentinel absent).
if (defined('VELOOM_EDITION') && VELOOM_EDITION !== 'free') {
    $errors[] = 'edition mismatch: expected free, got ' . VELOOM_EDITION;
}

echo "[smoke] VELOOM_EDITION=" . (defined('VELOOM_EDITION') ? VELOOM_EDITION : '(undefined)') . "\n";
echo "[smoke] firing WordPress lifecycle hooks against stripped source...\n";

try {
    // The entry registers its boot on plugins_loaded (priority 5). Fire it, then
    // the REST/init/admin actions so every free controller and service is
    // eagerly constructed — that is where a missing premium class would fatal.
    if (function_exists('do_action')) {
        do_action('plugins_loaded');
        do_action('init');
        do_action('rest_api_init');
        do_action('admin_menu');
    }
} catch (\Throwable $e) {
    $errors[] = get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
}

// ---------------------------------------------------------------------------
// Additionally: reflect over every free-shipped class file and force it to
// load. A class that references a stripped premium class in a way PHP resolves
// at declaration time (extends/implements/trait/constant) fatals on load.
// ---------------------------------------------------------------------------
$srcIter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($tmp . '/src', FilesystemIterator::SKIP_DOTS)
);
foreach ($srcIter as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $rel   = str_replace($tmp . '/src/', '', str_replace(DIRECTORY_SEPARATOR, '/', $file->getRealPath()));
    $class = 'Veloom\\' . str_replace('/', '\\', substr($rel, 0, -4));
    try {
        // class_exists triggers the autoloader; true forces autoload.
        if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class) && ! enum_exists($class)) {
            // Not a class-like symbol (could be a functions file); skip silently.
            continue;
        }
    } catch (\Throwable $e) {
        $errors[] = 'LOAD ' . $class . ' -> ' . get_class($e) . ': ' . $e->getMessage();
    }
}

if ($errors !== []) {
    fwrite(STDERR, "\nSMOKE FAIL: the generated free build would fatal:\n");
    foreach ($errors as $err) {
        fwrite(STDERR, "  - {$err}\n");
    }
    exit(1);
}

echo "\n[smoke] PASS (free): generated free build boots and all free classes load cleanly.\n";

// ---------------------------------------------------------------------------
// Run the PREMIUM phase in a fresh subprocess (full source, no strip).
// ---------------------------------------------------------------------------
echo "[smoke] running premium phase (full source) in a subprocess...\n";
$premiumCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --premium';
$premiumOut = shell_exec($premiumCmd . ' 2>&1');
echo $premiumOut;
if (! is_string($premiumOut) || ! str_contains($premiumOut, 'PASS (premium)')) {
    fwrite(STDERR, "SMOKE FAIL: premium phase did not pass.\n");
    exit(1);
}

echo "\n[smoke] ALL PASS: both the generated free build and the full premium build boot cleanly.\n";
exit(0);
