<?php

declare(strict_types=1);

namespace Blockshift\CDN;

use Blockshift\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

final class CdnHeaderMiddleware
{
    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function apply(WP_REST_Response $response, WP_REST_Request $request): void
    {
        if (! $this->settings->isEnabled('enable_cdn_headers')) {
            return;
        }

        if (! in_array(strtoupper($request->get_method()), ['GET', 'HEAD'], true)) {
            return;
        }

        if ($response->get_status() < 200 || $response->get_status() >= 300) {
            return;
        }

        $tags = $this->determineRouteTags($request, $response->get_data());

        if ($tags === []) {
            return;
        }

        $surrogateKey = implode(' ', $tags);
        $cacheTags = implode(',', $tags);

        $response->header('Surrogate-Key', $surrogateKey);
        $response->header('Cache-Tags', $cacheTags);

        $edgeTtl = max(60, (int) $this->settings->get('cache_ttl', 300));
        $response->header('Surrogate-Control', sprintf('max-age=%d, stale-while-revalidate=86400', $edgeTtl));
        $response->header('CDN-Cache-Control', sprintf('public, max-age=%d, s-maxage=%d, stale-while-revalidate=86400', $edgeTtl, $edgeTtl));
    }

    /**
     * @return array<int, string>
     */
    public function determineRouteTags(WP_REST_Request $request, mixed $data): array
    {
        $route = ltrim($request->get_route(), '/');
        $segments = explode('/', $route);

        // e.g. blockshift/v1/posts/42
        if (count($segments) < 3 || $segments[0] !== 'blockshift') {
            return ['blockshift'];
        }

        $resource = $segments[2];
        $idOrSub = $segments[3] ?? null;

        $tags = ['blockshift', $resource . ':collection'];

        if ($idOrSub !== null && $idOrSub !== '' && is_numeric($idOrSub)) {
            $tags[] = $resource . ':item:' . (int) $idOrSub;
        }

        if (is_array($data)) {
            if (isset($data['item']['id']) && is_numeric($data['item']['id'])) {
                $tags[] = $resource . ':item:' . (int) $data['item']['id'];
            } elseif (isset($data['items']) && is_array($data['items'])) {
                foreach (array_slice($data['items'], 0, 20) as $item) {
                    if (is_array($item) && isset($item['id']) && is_numeric($item['id'])) {
                        $tags[] = $resource . ':item:' . (int) $item['id'];
                    }
                }
            }
        }

        return array_values(array_unique($tags));
    }
}
