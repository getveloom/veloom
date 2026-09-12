<?php

declare(strict_types=1);

/**
 * veloom → Freemius deployment (self-contained, CI-friendly).
 *
 * Replaces the buttonizer/freemius-deploy action, whose container reads
 * credentials via $_ENV — which is empty under PHP CLI's default
 * `variables_order` ("GPCS", no "E"), producing a broken API path
 * (`/developers/developer_id/…`) even when the GitHub secrets are correct.
 *
 * This script reads credentials via getenv() (independent of variables_order),
 * clones the official Freemius PHP SDK on demand, uploads the ZIP as a new tag,
 * and sets its release mode. It prints actionable errors and exits non-zero on
 * failure so CI actually fails instead of going green on a rejected upload.
 *
 * Required env:
 *   FS_DEV_ID       Freemius developer ID (numeric)
 *   FS_PUBLIC_KEY   pk_…
 *   FS_SECRET_KEY   sk_…   (sensitive)
 *   FS_PLUGIN_ID    product ID (numeric)
 *   FS_ZIP          path to the full-source ZIP to upload
 *   FS_VERSION      version string (e.g. 1.0.0-beta.1)
 * Optional env:
 *   FS_RELEASE_MODE pending (default) | beta | released
 *   FS_SANDBOX      "true" to run against the Freemius sandbox (dry-ish)
 */

function fail(string $msg): never
{
    fwrite(STDERR, "[freemius-deploy] ERROR: {$msg}\n");
    exit(1);
}

function envOrFail(string $key): string
{
    $v = getenv($key);
    if ($v === false || trim($v) === '') {
        fail("missing required env {$key}");
    }
    return trim($v);
}

$devId      = envOrFail('FS_DEV_ID');
$publicKey  = envOrFail('FS_PUBLIC_KEY');
$secretKey  = envOrFail('FS_SECRET_KEY');
$pluginId   = envOrFail('FS_PLUGIN_ID');
$zip        = envOrFail('FS_ZIP');
$version    = envOrFail('FS_VERSION');
$releaseRaw = getenv('FS_RELEASE_MODE');
$releaseMode = ($releaseRaw === false || trim($releaseRaw) === '') ? 'pending' : trim($releaseRaw);
$sandbox    = getenv('FS_SANDBOX') === 'true';

if (! is_readable($zip)) {
    fail("ZIP not readable: {$zip}");
}
if (! ctype_digit($devId)) {
    fail("FS_DEV_ID must be numeric, got a non-numeric value (len " . strlen($devId) . ')');
}
if (! ctype_digit($pluginId)) {
    fail("FS_PLUGIN_ID must be numeric");
}

echo "[freemius-deploy] dev_id={$devId} plugin_id={$pluginId} version={$version} "
    . "release_mode={$releaseMode} sandbox=" . ($sandbox ? 'true' : 'false') . "\n";
echo "[freemius-deploy] zip={$zip} (" . number_format((int) filesize($zip)) . " bytes)\n";

// ---------------------------------------------------------------------------
// Obtain the official Freemius PHP SDK.
// ---------------------------------------------------------------------------
$sdkDir = getenv('FS_SDK_DIR') ?: (sys_get_temp_dir() . '/freemius-php-sdk');
if (! is_file($sdkDir . '/freemius/Freemius.php')) {
    echo "[freemius-deploy] cloning Freemius PHP SDK into {$sdkDir}...\n";
    $clone = 'git clone --depth 1 https://github.com/Freemius/freemius-php-sdk.git '
        . escapeshellarg($sdkDir) . ' 2>&1';
    exec($clone, $out, $code);
    if ($code !== 0) {
        fail("git clone of Freemius SDK failed:\n" . implode("\n", $out));
    }
}

require_once $sdkDir . '/freemius/FreemiusBase.php';
require_once $sdkDir . '/freemius/Freemius.php';

// ---------------------------------------------------------------------------
// Deploy.
// ---------------------------------------------------------------------------
$api = new Freemius_Api('developer', $devId, $publicKey, $secretKey, $sandbox);

// Does this version already exist?
$tagsPath = 'plugins/' . $pluginId . '/tags.json';
$existing = $api->Api($tagsPath, 'GET');

if (is_object($existing) && isset($existing->error)) {
    fail("Freemius API rejected the tags query: " . json_encode($existing->error));
}

$already = false;
if (is_object($existing) && isset($existing->tags) && is_array($existing->tags)) {
    foreach ($existing->tags as $tag) {
        if (isset($tag->version) && (string) $tag->version === $version) {
            $already = true;
            break;
        }
    }
}

if ($already) {
    echo "[freemius-deploy] version {$version} already deployed — nothing to upload.\n";
    exit(0);
}

echo "[freemius-deploy] uploading new tag...\n";
$deploy = $api->Api($tagsPath, 'POST', [
    'add_contributor' => false,
], [
    'file' => $zip,
]);

if (! is_object($deploy) || ! isset($deploy->id)) {
    fail("upload failed / unexpected response: " . json_encode($deploy));
}

echo "[freemius-deploy] uploaded tag id={$deploy->id}\n";

// Set release mode.
$put = $api->Api('plugins/' . $pluginId . '/tags/' . $deploy->id . '.json', 'PUT', [
    'release_mode' => $releaseMode,
]);

if (is_object($put) && isset($put->error)) {
    fail("uploaded but failed to set release_mode={$releaseMode}: " . json_encode($put->error));
}

echo "[freemius-deploy] SUCCESS: version {$version} deployed (release_mode={$releaseMode}).\n";
exit(0);
