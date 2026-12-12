<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Developer\SdkCompatibilityChecker;
use Veloom\Developer\WebhookSimulator;
use Veloom\OpenAPI\Generator;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Developer Portal Controller — Phase 24.
 *
 * Endpoints:
 *   GET  /developer/portal           — self-hosted HTML developer portal (CSP-safe, no external CDN)
 *   GET  /developer/changelog        — machine-readable changelog as structured JSON
 *   GET  /developer/status           — public status page (uptime, version, last deploy)
 *   GET  /sdk/compatibility          — SDK version compatibility check
 *   POST /developer/webhook-simulate — send a test webhook and return full HTTP exchange
 */
final class DeveloperPortalController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly Generator $openApiGenerator,
        private readonly SdkCompatibilityChecker $compatibilityChecker,
        private readonly WebhookSimulator $webhookSimulator,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        // GET /developer/portal
        register_rest_route($base, '/developer/portal', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'portal'],
            'permission_callback' => '__return_true',
        ]]);

        // GET /developer/changelog
        register_rest_route($base, '/developer/changelog', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'changelog'],
            'permission_callback' => '__return_true',
        ]]);

        // GET /developer/status
        register_rest_route($base, '/developer/status', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'status'],
            'permission_callback' => '__return_true',
        ]]);

        // GET /sdk/compatibility
        register_rest_route($base, '/sdk/compatibility', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'compatibility'],
            'permission_callback' => '__return_true',
            'args'                => [
                'sdk_version' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'SDK version to check (e.g. "1.3.0"). Also readable from X-veloom-SDK-Version header.',
                ],
            ],
        ]]);

        // POST /developer/webhook-simulate
        register_rest_route($base, '/developer/webhook-simulate', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'webhookSimulate'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? '__return_true',
            'args'                => [
                'target_url' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'esc_url_raw',
                    'description'       => 'Endpoint URL to send the test webhook to.',
                ],
                'event' => [
                    'type'              => 'string',
                    'default'           => 'content_published',
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Event type to simulate.',
                ],
                'secret' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'HMAC secret to sign the payload (optional).',
                ],
                'payload' => [
                    'type'        => 'object',
                    'default'     => [],
                    'description' => 'Custom payload fields to merge into the test event (optional).',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    /**
     * GET /developer/portal
     *
     * Returns a complete, self-contained HTML developer portal powered by the
     * live OpenAPI 3.1 spec. No external CDN, no external JS — fully CSP-safe.
     * Includes an interactive API explorer, SDK download buttons, and changelog.
     */
    public function portal(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'developer:portal';
        $cached   = $this->cache->get('veloom_developer', $cacheKey);

        if (is_string($cached) && $cached !== '') {
            return new WP_REST_Response($cached, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]);
        }

        $spec        = $this->openApiGenerator->generate();
        $specJson    = json_encode($spec, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $version     = defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.2';
        $siteUrl     = home_url();
        $apiBase     = rest_url($this->namespace);
        $portalTheme = (string) apply_filters('veloom/portal_theme', 'dark');
        $sdkUrl      = rest_url($this->namespace . '/sdk/typescript');
        $zodUrl      = rest_url($this->namespace . '/sdk/zod');

        $html = $this->renderPortalHtml(
            version: $version,
            siteUrl: $siteUrl,
            apiBase: $apiBase,
            specJson: $specJson,
            theme: $portalTheme,
            sdkUrl: $sdkUrl,
            zodUrl: $zodUrl,
        );

        $this->cache->set('veloom_developer', $cacheKey, $html, $this->ttl(), ['developer:collection']);

        return new WP_REST_Response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * GET /developer/changelog
     *
     * Returns the plugin changelog as machine-readable structured JSON.
     * Parsed from the readme.txt WordPress plugin standard format.
     *
     * Response shape: {versions: [{version, date, entries: string[]}]}
     */
    public function changelog(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $cacheKey = 'developer:changelog';
        $cached   = $this->cache->get('veloom_developer', $cacheKey);

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $parsed = $this->parseChangelog();

        $this->cache->set('veloom_developer', $cacheKey, $parsed, $this->ttl(), ['developer:collection']);

        return $this->respond($parsed);
    }

    /**
     * GET /developer/status
     *
     * Returns a public status page payload: uptime, plugin version, last deploy
     * timestamp, and environment info.
     */
    public function status(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $version    = defined('VELOOM_VERSION') ? VELOOM_VERSION : '1.0.0-beta.2';
        $lastDeploy = (string) get_option('veloom_last_deploy_at', '');

        return $this->respond([
            'status'       => 'operational',
            'version'      => $version,
            'site_url'     => home_url(),
            'api_base'     => rest_url($this->namespace),
            'last_deploy'  => $lastDeploy !== '' ? $lastDeploy : null,
            'php_version'  => PHP_VERSION,
            'wp_version'   => get_bloginfo('version'),
            'timestamp'    => gmdate('c'),
        ]);
    }

    /**
     * GET /sdk/compatibility
     *
     * Compares the client SDK version against the live OpenAPI spec and returns
     * a compatibility report with any detected breaking changes.
     *
     * SDK version read from X-veloom-SDK-Version header or ?sdk_version= param.
     */
    public function compatibility(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        // Prefer the header; fall back to query param.
        $sdkVersion = (string) ($request->get_header('X-veloom-SDK-Version')
            ?? $request->get_param('sdk_version')
            ?? '');

        $result = $this->compatibilityChecker->check($sdkVersion);

        return $this->respond($result);
    }

    /**
     * POST /developer/webhook-simulate
     *
     * Sends a test event payload to any endpoint and returns the full HTTP
     * exchange (request headers, body, response status, latency).
     */
    public function webhookSimulate(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $targetUrl = (string) $request->get_param('target_url');
        $event     = (string) ($request->get_param('event') ?? 'content_published');
        $secret    = (string) ($request->get_param('secret') ?? '');
        $payload   = (array)  ($request->get_param('payload') ?? []);

        if ($targetUrl === '') {
            return $this->error('veloom_simulator_missing_url', 'target_url is required.', 400);
        }

        $result = $this->webhookSimulator->simulate($targetUrl, $event, $secret, $payload);

        return $this->respond($result, $result['success'] ? 200 : 422);
    }

    // ------------------------------------------------------------------
    // Portal HTML renderer
    // ------------------------------------------------------------------

    /**
     * Renders the self-contained developer portal HTML.
     * Pure PHP templating — no external JS, no external CSS, CSP-safe.
     */
    private function renderPortalHtml(
        string $version,
        string $siteUrl,
        string $apiBase,
        string $specJson,
        string $theme,
        string $sdkUrl,
        string $zodUrl,
    ): string {
        $isDark      = $theme !== 'light';
        $bg          = $isDark ? '#0f1117' : '#ffffff';
        $surface     = $isDark ? '#1a1d27' : '#f4f5f7';
        $border      = $isDark ? '#2a2d3a' : '#e2e4e9';
        $text        = $isDark ? '#e2e4ef' : '#1a1d27';
        $muted       = $isDark ? '#8b8fa8' : '#6b7280';
        $accent      = '#10b981'; // veloom emerald
        $accentDark  = '#059669';
        $code        = $isDark ? '#1e2130' : '#f0f2f8';
        $codeText    = $isDark ? '#a5f3c0' : '#065f46';

        $endpoints = $this->extractEndpointSummary($specJson);
        $endpointRows = '';
        foreach ($endpoints as $ep) {
            $methodColor = match (strtoupper($ep['method'])) {
                'GET'    => '#3b82f6',
                'POST'   => '#10b981',
                'PUT'    => '#f59e0b',
                'DELETE' => '#ef4444',
                default  => '#8b8fa8',
            };
            $endpointRows .= sprintf(
                '<tr><td><span class="badge" style="background:%s">%s</span></td><td><code>%s</code></td><td>%s</td></tr>',
                esc_attr($methodColor),
                esc_html(strtoupper($ep['method'])),
                esc_html($ep['path']),
                esc_html($ep['summary'])
            );
        }

        $explorerSection = $this->renderExplorerSection($apiBase, $isDark, $code, $codeText, $border, $surface, $accent);

        return '<!DOCTYPE html>' . "\n" . '<html lang="en">' . "\n" . '<head>' . "\n" . '<meta charset="UTF-8">'
            . "\n" . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            . '<title>veloom Developer Portal — ' . ($siteUrl) . '</title>' . "\n" . '<style>' . "\n"
            . '  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }' . "\n"
            . '  body { font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; background: '
            . ($bg) . '; color: ' . ($text) . '; line-height: 1.6; }' . "\n" . '  a { color: ' . ($accent)
            . '; text-decoration: none; }' . "\n" . '  a:hover { color: ' . ($accentDark)
            . '; text-decoration: underline; }' . "\n" . '  code { background: ' . ($code) . '; color: '
            . ($codeText)
            . '; padding: 0.15em 0.45em; border-radius: 4px; font-size: 0.875em; font-family: \'JetBrains Mono\', \'Fira Code\', monospace; }'
            . "\n" . '  pre { background: ' . ($code) . '; color: ' . ($codeText)
            . '; padding: 1.25rem; border-radius: 8px; overflow-x: auto; font-size: 0.85em; font-family: monospace; white-space: pre-wrap; }'
            . "\n" . '  .container { max-width: 1100px; margin: 0 auto; padding: 0 1.5rem; }' . "\n"
            . '  .header { border-bottom: 1px solid ' . ($border) . '; padding: 1.25rem 0; }' . "\n"
            . '  .header-inner { display: flex; align-items: center; gap: 1rem; justify-content: space-between; }'
            . "\n"
            . '  .logo { display: flex; align-items: center; gap: 0.75rem; font-size: 1.25rem; font-weight: 700; color: '
            . ($text) . '; }' . "\n" . '  .logo-dot { width: 10px; height: 10px; background: ' . ($accent)
            . '; border-radius: 2px; display: inline-block; }' . "\n" . '  .badge-version { background: '
            . ($accent) . '22; color: ' . ($accent)
            . '; padding: 0.25em 0.65em; border-radius: 999px; font-size: 0.8rem; font-weight: 600; }' . "\n"
            . '  .nav { display: flex; gap: 1.5rem; font-size: 0.9rem; color: ' . ($muted) . '; }' . "\n"
            . '  .hero { padding: 3rem 0 2rem; border-bottom: 1px solid ' . ($border) . '; }' . "\n"
            . '  .hero h1 { font-size: 2rem; font-weight: 800; margin-bottom: 0.5rem; }' . "\n"
            . '  .hero p { color: ' . ($muted) . '; font-size: 1.05rem; max-width: 600px; }' . "\n"
            . '  .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem; margin: 2rem 0; }'
            . "\n" . '  .card { background: ' . ($surface) . '; border: 1px solid ' . ($border)
            . '; border-radius: 10px; padding: 1.5rem; }' . "\n"
            . '  .card h3 { font-size: 1rem; font-weight: 600; margin-bottom: 0.5rem; }' . "\n"
            . '  .card p { font-size: 0.875rem; color: ' . ($muted) . '; }' . "\n"
            . '  .card .card-action { margin-top: 1rem; }' . "\n"
            . '  .btn { display: inline-block; padding: 0.5em 1.1em; border-radius: 6px; font-size: 0.875rem; font-weight: 600; cursor: pointer; border: none; transition: opacity .15s; }'
            . "\n" . '  .btn-primary { background: ' . ($accent) . '; color: #fff; }' . "\n"
            . '  .btn-primary:hover { opacity: 0.85; text-decoration: none; color: #fff; }' . "\n"
            . '  .btn-outline { background: transparent; border: 1px solid ' . ($border) . '; color: ' . ($text)
            . '; }' . "\n" . '  .btn-outline:hover { border-color: ' . ($accent) . '; color: ' . ($accent)
            . '; text-decoration: none; }' . "\n" . '  section { padding: 2.5rem 0; border-bottom: 1px solid '
            . ($border) . '; }' . "\n"
            . '  section h2 { font-size: 1.3rem; font-weight: 700; margin-bottom: 1.25rem; }' . "\n"
            . '  table { width: 100%; border-collapse: collapse; font-size: 0.875rem; }' . "\n"
            . '  th { text-align: left; padding: 0.6rem 0.75rem; color: ' . ($muted)
            . '; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.04em; border-bottom: 1px solid '
            . ($border) . '; }' . "\n" . '  td { padding: 0.6rem 0.75rem; border-bottom: 1px solid ' . ($border)
            . '; vertical-align: middle; }' . "\n" . '  tr:last-child td { border-bottom: none; }' . "\n"
            . '  .badge { display: inline-block; padding: 0.15em 0.55em; border-radius: 4px; font-size: 0.75rem; font-weight: 700; color: #fff; letter-spacing: 0.03em; }'
            . "\n" . '  .input-row { display: flex; gap: 0.5rem; margin-bottom: 0.75rem; flex-wrap: wrap; }'
            . "\n" . '  .input-row input, .input-row select { background: ' . ($code) . '; border: 1px solid '
            . ($border) . '; border-radius: 6px; padding: 0.5em 0.75em;' . "\n"
            . '    font-size: 0.875rem; color: ' . ($text) . '; flex: 1; min-width: 200px; outline: none; }'
            . "\n" . '  .input-row input:focus, .input-row select:focus { border-color: ' . ($accent) . '; }'
            . "\n" . '  #explorer-result { margin-top: 1rem; }' . "\n" . '  .footer { padding: 2rem 0; color: '
            . ($muted) . '; font-size: 0.825rem; text-align: center; }' . "\n" . '</style>' . "\n" . '</head>'
            . "\n" . '<body>' . "\n" . '<header class="header">' . "\n"
            . '  <div class="container header-inner">' . "\n" . '    <div class="logo">' . "\n"
            . '      <span class="logo-dot"></span> veloom' . "\n" . '      <span class="badge-version">v'
            . ($version) . '</span>' . "\n" . '    </div>' . "\n" . '    <nav class="nav">' . "\n"
            . '      <a href="#endpoints">Endpoints</a>' . "\n" . '      <a href="#explorer">Explorer</a>'
            . "\n" . '      <a href="#sdks">SDKs</a>' . "\n" . '      <a href="#changelog">Changelog</a>' . "\n"
            . '      <a href="' . ($apiBase) . '/openapi" target="_blank">OpenAPI ↗</a>' . "\n" . '    </nav>'
            . "\n" . '  </div>' . "\n" . '</header>' . "\n" . "\n" . '<main>' . "\n"
            . '  <section class="hero">' . "\n" . '    <div class="container">' . "\n"
            . '      <h1>Developer Portal</h1>' . "\n" . '      <p>Your local veloom API — version v'
            . ($version) . ' running on <a href="' . ($siteUrl) . '" target="_blank">' . ($siteUrl)
            . '</a>.</p>' . "\n" . '    </div>' . "\n" . '  </section>' . "\n" . "\n" . '  <section>' . "\n"
            . '    <div class="container">' . "\n" . '      <div class="grid">' . "\n"
            . '        <div class="card">' . "\n" . '          <h3>📄 OpenAPI Spec</h3>' . "\n"
            . '          <p>Live OpenAPI 3.1 document generated from your actual routes.</p>' . "\n"
            . '          <div class="card-action"><a href="' . ($apiBase)
            . '/openapi" class="btn btn-primary" target="_blank">View Spec</a></div>' . "\n" . '        </div>'
            . "\n" . '        <div class="card">' . "\n" . '          <h3>⚡ TypeScript SDK</h3>' . "\n"
            . '          <p>Fully typed client generated on-demand from the live spec.</p>' . "\n"
            . '          <div class="card-action"><a href="' . ($sdkUrl)
            . '" class="btn btn-outline" download="veloom-sdk.ts">Download SDK</a></div>' . "\n"
            . '        </div>' . "\n" . '        <div class="card">' . "\n"
            . '          <h3>🔷 Zod Schemas</h3>' . "\n"
            . '          <p>Runtime validation schemas matching the live API response shapes.</p>' . "\n"
            . '          <div class="card-action"><a href="' . ($zodUrl)
            . '" class="btn btn-outline" download="veloom-schemas.ts">Download Schemas</a></div>' . "\n"
            . '        </div>' . "\n" . '        <div class="card">' . "\n"
            . '          <h3>🏥 Health Dashboard</h3>' . "\n"
            . '          <p>Redis, JWT, SSE, and OpenAPI drift status in one view.</p>' . "\n"
            . '          <div class="card-action"><a href="' . ($apiBase)
            . '/health" class="btn btn-outline" target="_blank">Open Health</a></div>' . "\n" . '        </div>'
            . "\n" . '      </div>' . "\n" . '    </div>' . "\n" . '  </section>' . "\n" . "\n"
            . '  <section id="endpoints">' . "\n" . '    <div class="container">' . "\n"
            . '      <h2>API Endpoints</h2>' . "\n" . '      <table>' . "\n"
            . '        <thead><tr><th>Method</th><th>Path</th><th>Summary</th></tr></thead>' . "\n"
            . '        <tbody>' . ($endpointRows) . '</tbody>' . "\n" . '      </table>' . "\n" . '    </div>'
            . "\n" . '  </section>' . "\n" . "\n" . '  ' . ($explorerSection) . "\n" . "\n"
            . '  <section id="sdks">' . "\n" . '    <div class="container">' . "\n"
            . '      <h2>SDK Downloads</h2>' . "\n" . '      <div class="grid">' . "\n"
            . '        <div class="card">' . "\n" . '          <h3>@veloom/react</h3>' . "\n"
            . '          <p>React hooks: <code>usePost</code>, <code>usePosts</code>, <code>useSite</code>, <code>useLiveSync</code></p>'
            . "\n" . '          <div class="card-action"><a href="' . ($apiBase)
            . '/sdk/react" class="btn btn-outline" download="veloom-react.ts">Download</a></div>' . "\n"
            . '        </div>' . "\n" . '        <div class="card">' . "\n" . '          <h3>@veloom/next</h3>'
            . "\n"
            . '          <p>Next.js integration: <code>generateStaticParams</code>, <code>veloomMetadata()</code>, ISR helpers</p>'
            . "\n" . '          <div class="card-action"><a href="' . ($apiBase)
            . '/sdk/next" class="btn btn-outline" download="veloom-next.ts">Download</a></div>' . "\n"
            . '        </div>' . "\n" . '        <div class="card">' . "\n" . '          <h3>@veloom/nuxt</h3>'
            . "\n" . '          <p>Nuxt 3 module + <code>$veloom</code> plugin + auto-imported composables</p>'
            . "\n" . '          <div class="card-action"><a href="' . ($apiBase)
            . '/sdk/nuxt" class="btn btn-outline" download="veloom-nuxt.ts">Download</a></div>' . "\n"
            . '        </div>' . "\n" . '        <div class="card">' . "\n" . '          <h3>@veloom/astro</h3>'
            . "\n" . '          <p>Astro Content Collections loader sourcing entries at build time</p>' . "\n"
            . '          <div class="card-action"><a href="' . ($apiBase)
            . '/sdk/astro" class="btn btn-outline" download="veloom-astro.ts">Download</a></div>' . "\n"
            . '        </div>' . "\n" . '      </div>' . "\n" . '    </div>' . "\n" . '  </section>' . "\n"
            . "\n" . '  <section id="changelog">' . "\n" . '    <div class="container">' . "\n"
            . '      <h2>Changelog</h2>' . "\n" . '      <div id="changelog-content" style="color:' . ($muted)
            . ';font-size:0.875rem;">Loading…</div>' . "\n" . '    </div>' . "\n" . '  </section>' . "\n"
            . '</main>' . "\n" . "\n" . '<footer class="footer">' . "\n" . '  <div class="container">' . "\n"
            . '    veloom v' . ($version)
            . ' — <a href="https://veloom.dev" target="_blank">veloom.dev</a> — <a href="' . ($apiBase)
            . '/developer/status">API Status</a>' . "\n" . '  </div>' . "\n" . '</footer>' . "\n" . "\n"
            . '<script>' . "\n" . '(function(){' . "\n"
            . '  // Populate changelog from the /developer/changelog endpoint.' . "\n" . '  fetch(\''
            . ($apiBase) . '/developer/changelog\')' . "\n" . '    .then(function(r){ return r.json(); })'
            . "\n" . '    .then(function(data){' . "\n"
            . '      var el = document.getElementById(\'changelog-content\');' . "\n" . '      if(!el) return;'
            . "\n" . '      var html = \'\';' . "\n"
            . '      (data.versions || []).slice(0,8).forEach(function(v){' . "\n"
            . '        html += \'<div style="margin-bottom:1.25rem">\';' . "\n"
            . '        html += \'<h3 style="font-size:0.95rem;font-weight:700;margin-bottom:0.35rem">v\' + v.version + \'</h3>\';'
            . "\n" . '        html += \'<ul style="padding-left:1.25rem">\';' . "\n"
            . '        (v.entries || []).forEach(function(e){' . "\n"
            . '          html += \'<li style="margin-bottom:0.2rem">\' + e + \'</li>\';' . "\n" . '        });'
            . "\n" . '        html += \'</ul></div>\';' . "\n" . '      });' . "\n"
            . '      el.innerHTML = html || \'<p>No changelog entries found.</p>\';' . "\n" . '    })' . "\n"
            . '    .catch(function(){ document.getElementById(\'changelog-content\').textContent = \'Could not load changelog.\'; });'
            . "\n" . "\n" . '  // Explorer: submit request.' . "\n"
            . '  var explorerForm = document.getElementById(\'explorer-form\');' . "\n" . '  if(explorerForm){'
            . "\n" . '    explorerForm.addEventListener(\'submit\', function(e){' . "\n"
            . '      e.preventDefault();' . "\n"
            . '      var method = document.getElementById(\'exp-method\').value;' . "\n"
            . '      var path   = document.getElementById(\'exp-path\').value.trim();' . "\n"
            . '      var token  = document.getElementById(\'exp-token\').value.trim();' . "\n"
            . '      var result = document.getElementById(\'explorer-result\');' . "\n"
            . '      if(!path){ return; }' . "\n" . '      var url = \'' . ($apiBase)
            . '\' + (path.startsWith(\'/\') ? path : \'/\' + path);' . "\n"
            . '      var opts = { method: method, headers: { \'Content-Type\': \'application/json\' } };' . "\n"
            . '      if(token){ opts.headers[\'Authorization\'] = \'Bearer \' + token; }' . "\n"
            . '      result.innerHTML = \'<pre style="opacity:0.6">Sending \' + method + \' \' + url + \'…</pre>\';'
            . "\n" . '      fetch(url, opts)' . "\n"
            . '        .then(function(r){ return r.text().then(function(t){ return { status: r.status, body: t }; }); })'
            . "\n" . '        .then(function(r){' . "\n" . '          var pretty = \'\';' . "\n"
            . '          try{ pretty = JSON.stringify(JSON.parse(r.body), null, 2); } catch(x){ pretty = r.body; }'
            . "\n" . '          result.innerHTML = \'<pre>HTTP \' + r.status + \'' . "\n" . "\n"
            . '\' + pretty.slice(0, 8192) + \'</pre>\';' . "\n" . '        })' . "\n"
            . '        .catch(function(err){ result.innerHTML = \'<pre>Error: \' + err.message + \'</pre>\'; });'
            . "\n" . '    });' . "\n" . '  }' . "\n" . '})();' . "\n" . '</script>' . "\n" . '</body>' . "\n"
            . '</html>';
    }

    /**
     * Renders the interactive API explorer section.
     */
    private function renderExplorerSection(
        string $apiBase,
        bool $isDark,
        string $code,
        string $codeText,
        string $border,
        string $surface,
        string $accent,
    ): string {
        return '  <section id="explorer">' . "\n" . '    <div class="container">' . "\n"
            . '      <h2>API Explorer</h2>' . "\n"
            . '      <p style="margin-bottom:1.25rem;font-size:0.875rem;color:#8b8fa8">Try API requests directly from the browser. Uses your site\'s bearer token for authentication.</p>'
            . "\n" . '      <form id="explorer-form" style="background:' . ($surface) . ';border:1px solid '
            . ($border) . ';border-radius:10px;padding:1.5rem">' . "\n" . '        <div class="input-row">'
            . "\n" . '          <select id="exp-method" style="max-width:120px">' . "\n"
            . '            <option>GET</option><option>POST</option><option>PUT</option><option>DELETE</option>'
            . "\n" . '          </select>' . "\n"
            . '          <input id="exp-path" type="text" placeholder="/posts" value="/site" />' . "\n"
            . '          <input id="exp-token" type="text" placeholder="Bearer token (optional)" />' . "\n"
            . '          <button type="submit" class="btn btn-primary">Send</button>' . "\n" . '        </div>'
            . "\n" . '      </form>' . "\n" . '      <div id="explorer-result"></div>' . "\n" . '    </div>'
            . "\n" . '  </section>';
    }

    /**
     * Extract a flat endpoint summary from the OpenAPI spec JSON for the endpoint table.
     *
     * @return array<int, array{method: string, path: string, summary: string}>
     */
    private function extractEndpointSummary(string $specJson): array
    {
        $spec      = json_decode($specJson, true) ?? [];
        $endpoints = [];

        foreach ($spec['paths'] ?? [] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (! is_array($operation)) {
                    continue;
                }

                $endpoints[] = [
                    'method'  => strtoupper($method),
                    'path'    => $path,
                    'summary' => (string) ($operation['summary'] ?? ''),
                ];
            }
        }

        return $endpoints;
    }

    /**
     * Parse the WordPress readme.txt changelog section into structured JSON.
     *
     * @return array{versions: array<int, array{version: string, entries: string[]}>}
     */
    private function parseChangelog(): array
    {
        $readmePath = VELOOM_DIR . 'readme.txt';
        $versions   = [];

        if (! file_exists($readmePath)) {
            return ['versions' => $versions];
        }

        $content  = file_get_contents($readmePath) ?: '';
        $inLog    = false;
        $current  = null;

        foreach (explode("\n", $content) as $line) {
            $line = rtrim($line);

            if (! $inLog) {
                if (str_starts_with($line, '== Changelog ==')) {
                    $inLog = true;
                }
                continue;
            }

            // Version header: "= 1.4.0 ="
            if (preg_match('/^= ([\d.]+) =/', $line, $m)) {
                if ($current !== null) {
                    $versions[] = $current;
                }
                $current = ['version' => $m[1], 'entries' => []];
                continue;
            }

            // Bullet entry: "* Some feature."
            if ($current !== null && preg_match('/^\* (.+)/', $line, $m)) {
                $current['entries'][] = $m[1];
            }

            // Stop after "== Upgrade Notice =="
            if (str_starts_with($line, '== ')) {
                if ($current !== null) {
                    $versions[] = $current;
                    $current    = null;
                }
                break;
            }
        }

        if ($current !== null) {
            $versions[] = $current;
        }

        return ['versions' => $versions];
    }
}
