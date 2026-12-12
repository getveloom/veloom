<?php

declare(strict_types=1);

namespace Veloom\Observability;

/**
 * Generates documented patterns for running veloom behind edge workers.
 *
 * Produces TypeScript/JavaScript snippet files for:
 *   - Cloudflare Workers (Cache API + KV namespace)
 *   - Fastly Compute (Rust-style fetch with cache overrides)
 *
 * These are static code templates that teams can copy into their edge
 * worker projects. They are served via GET /veloom/v1/metrics/edge-patterns.
 */
final class EdgeWorkerDocGenerator
{
    /**
     * @return array<string, string>
     */
    public function generate(string $veloomApiUrl): array
    {
        return [
            'cloudflare' => $this->cloudflareWorker($veloomApiUrl),
            'fastly'     => $this->fastlyCompute($veloomApiUrl),
        ];
    }

    private function cloudflareWorker(string $apiUrl): string
    {
        $apiUrl = rtrim($apiUrl, '/');

        return '/**' . "\n" . ' * veloom × Cloudflare Workers' . "\n" . ' * --------------------------------'
            . "\n" . ' * Cache veloom API responses at the edge using the Cache API.' . "\n"
            . ' * Deploy this as a Cloudflare Worker in front of your veloom WordPress install.' . "\n" . ' *'
            . "\n" . ' * Required environment variables:' . "\n"
            . ' *   VELOOM_TOKEN  — Bearer token for authenticated endpoints' . "\n"
            . ' *   VELOOM_ORIGIN — Base URL, e.g. "' . ($apiUrl) . '"' . "\n" . ' */' . "\n" . "\n"
            . 'export default {' . "\n" . '  async fetch(request, env, ctx) {' . "\n"
            . '    const url = new URL(request.url);' . "\n" . "\n"
            . '    // Only cache GET requests to the veloom API namespace.' . "\n"
            . '    if (!url.pathname.startsWith(\'/wp-json/veloom/\') || request.method !== \'GET\') {' . "\n"
            . '      return fetch(request);' . "\n" . '    }' . "\n" . "\n"
            . '    const cacheKey = new Request(url.toString());' . "\n"
            . '    const cache    = caches.default;' . "\n"
            . '    const cached   = await cache.match(cacheKey);' . "\n" . "\n" . '    if (cached) {' . "\n"
            . '      return new Response(cached.body, {' . "\n" . '        status:  cached.status,' . "\n"
            . '        headers: { ...Object.fromEntries(cached.headers), \'X-veloom-Cache\': \'HIT\' },' . "\n"
            . '      });' . "\n" . '    }' . "\n" . "\n" . '    const origin   = env.VELOOM_ORIGIN ?? \''
            . ($apiUrl) . '\';' . "\n" . '    const upstream = new URL(origin + url.pathname + url.search);'
            . "\n" . '    const response = await fetch(upstream.toString(), {' . "\n"
            . '      headers: { Authorization: \'Bearer \' + (env.VELOOM_TOKEN ?? \'\') },' . "\n" . '    });'
            . "\n" . "\n" . '    if (response.ok) {' . "\n"
            . '      const toCache = new Response(response.clone().body, {' . "\n"
            . '        status:  response.status,' . "\n" . '        headers: {' . "\n"
            . '          ...Object.fromEntries(response.headers),' . "\n"
            . '          \'Cache-Control\': \'public, s-maxage=60, stale-while-revalidate=30\',' . "\n"
            . '          \'X-veloom-Cache\': \'MISS\',' . "\n" . '        },' . "\n" . '      });' . "\n"
            . '      ctx.waitUntil(cache.put(cacheKey, toCache));' . "\n" . '    }' . "\n" . "\n"
            . '    return response;' . "\n" . '  },' . "\n" . '};';
    }

    private function fastlyCompute(string $apiUrl): string
    {
        $apiUrl = rtrim($apiUrl, '/');

        return '/**' . "\n" . ' * veloom × Fastly Compute' . "\n" . ' * ---------------------------' . "\n"
            . ' * Cache veloom API responses at the edge using Fastly\'s fetch API.' . "\n"
            . ' * Requires @fastly/js-compute runtime.' . "\n" . ' *' . "\n"
            . ' * Set backend "veloom_origin" to "' . ($apiUrl) . '" in your fastly.toml.' . "\n" . ' */' . "\n"
            . 'import { CacheOverride } from \'fastly:cache-override\';' . "\n" . "\n"
            . 'addEventListener(\'fetch\', (event) => {' . "\n"
            . '  event.respondWith(handleRequest(event.request));' . "\n" . '});' . "\n" . "\n"
            . 'async function handleRequest(request: Request): Promise<Response> {' . "\n"
            . '  const url = new URL(request.url);' . "\n" . "\n"
            . '  if (!url.pathname.startsWith(\'/wp-json/veloom/\') || request.method !== \'GET\') {' . "\n"
            . '    return fetch(request, { backend: \'veloom_origin\' });' . "\n" . '  }' . "\n" . "\n"
            . '  const cacheOverride = new CacheOverride(\'override\', {' . "\n" . '    ttl: 60,' . "\n"
            . '    swr: 30,' . "\n" . '  });' . "\n" . "\n" . '  const response = await fetch(request, {' . "\n"
            . '    backend: \'veloom_origin\',' . "\n" . '    cacheOverride,' . "\n" . '  });' . "\n" . "\n"
            . '  return new Response(response.body, {' . "\n" . '    status:  response.status,' . "\n"
            . '    headers: {' . "\n" . '      ...Object.fromEntries(response.headers),' . "\n"
            . '      \'X-veloom-Cache\': response.headers.get(\'Age\') ? \'HIT\' : \'MISS\',' . "\n" . '    },'
            . "\n" . '  });' . "\n" . '}';
    }
}
