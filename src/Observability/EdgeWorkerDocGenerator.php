<?php

declare(strict_types=1);

namespace TypeBlock\Observability;

/**
 * Generates documented patterns for running TypeBlock behind edge workers.
 *
 * Produces TypeScript/JavaScript snippet files for:
 *   - Cloudflare Workers (Cache API + KV namespace)
 *   - Fastly Compute (Rust-style fetch with cache overrides)
 *
 * These are static code templates that teams can copy into their edge
 * worker projects. They are served via GET /typeblock/v1/metrics/edge-patterns.
 */
final class EdgeWorkerDocGenerator
{
    /**
     * @return array<string, string>
     */
    public function generate(string $typeblockApiUrl): array
    {
        return [
            'cloudflare' => $this->cloudflareWorker($typeblockApiUrl),
            'fastly'     => $this->fastlyCompute($typeblockApiUrl),
        ];
    }

    private function cloudflareWorker(string $apiUrl): string
    {
        $apiUrl = rtrim($apiUrl, '/');

        return <<<JS
/**
 * TypeBlock × Cloudflare Workers
 * --------------------------------
 * Cache TypeBlock API responses at the edge using the Cache API.
 * Deploy this as a Cloudflare Worker in front of your TypeBlock WordPress install.
 *
 * Required environment variables:
 *   TYPEBLOCK_TOKEN  — Bearer token for authenticated endpoints
 *   TYPEBLOCK_ORIGIN — Base URL, e.g. "{$apiUrl}"
 */

export default {
  async fetch(request, env, ctx) {
    const url = new URL(request.url);

    // Only cache GET requests to the TypeBlock API namespace.
    if (!url.pathname.startsWith('/wp-json/typeblock/') || request.method !== 'GET') {
      return fetch(request);
    }

    const cacheKey = new Request(url.toString());
    const cache    = caches.default;
    const cached   = await cache.match(cacheKey);

    if (cached) {
      return new Response(cached.body, {
        status:  cached.status,
        headers: { ...Object.fromEntries(cached.headers), 'X-TypeBlock-Cache': 'HIT' },
      });
    }

    const origin   = env.TYPEBLOCK_ORIGIN ?? '{$apiUrl}';
    const upstream = new URL(origin + url.pathname + url.search);
    const response = await fetch(upstream.toString(), {
      headers: { Authorization: 'Bearer ' + (env.TYPEBLOCK_TOKEN ?? '') },
    });

    if (response.ok) {
      const toCache = new Response(response.clone().body, {
        status:  response.status,
        headers: {
          ...Object.fromEntries(response.headers),
          'Cache-Control': 'public, s-maxage=60, stale-while-revalidate=30',
          'X-TypeBlock-Cache': 'MISS',
        },
      });
      ctx.waitUntil(cache.put(cacheKey, toCache));
    }

    return response;
  },
};
JS;
    }

    private function fastlyCompute(string $apiUrl): string
    {
        $apiUrl = rtrim($apiUrl, '/');

        return <<<TS
/**
 * TypeBlock × Fastly Compute
 * ---------------------------
 * Cache TypeBlock API responses at the edge using Fastly's fetch API.
 * Requires @fastly/js-compute runtime.
 *
 * Set backend "typeblock_origin" to "{$apiUrl}" in your fastly.toml.
 */
import { CacheOverride } from 'fastly:cache-override';

addEventListener('fetch', (event) => {
  event.respondWith(handleRequest(event.request));
});

async function handleRequest(request: Request): Promise<Response> {
  const url = new URL(request.url);

  if (!url.pathname.startsWith('/wp-json/typeblock/') || request.method !== 'GET') {
    return fetch(request, { backend: 'typeblock_origin' });
  }

  const cacheOverride = new CacheOverride('override', {
    ttl: 60,
    swr: 30,
  });

  const response = await fetch(request, {
    backend: 'typeblock_origin',
    cacheOverride,
  });

  return new Response(response.body, {
    status:  response.status,
    headers: {
      ...Object.fromEntries(response.headers),
      'X-TypeBlock-Cache': response.headers.get('Age') ? 'HIT' : 'MISS',
    },
  });
}
TS;
    }
}
