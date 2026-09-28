<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;
use WP_REST_Response;

final class SitemapController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'sitemap';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly MultilingualProviderRegistry $multilingual
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getJsonSitemap'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/sitemap.xml',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getXmlSitemap'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );

        register_rest_route(
            $this->namespace,
            '/sitemap.json',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'getJsonSitemap'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function getJsonSitemap(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $cached = $this->cache->get('site', 'sitemap_json');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $urls = $this->collectSitemapEntries();

        $payload = [
            'total' => count($urls),
            'generatedAt' => gmdate('Y-m-d\TH:i:sP'),
            'urls' => $urls,
        ];

        $this->cache->set('site', 'sitemap_json', $payload, $this->ttl(), ['site:collection', 'posts:collection', 'pages:collection']);

        return $this->respond($payload);
    }

    public function getXmlSitemap(WP_REST_Request $request): WP_REST_Response
    {
        $entries = $this->collectSitemapEntries();

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        if ($this->multilingual->hasActiveProvider()) {
            $xml .= ' xmlns:xhtml="http://www.w3.org/1999/xhtml"';
        }
        $xml .= '>' . "\n";

        foreach ($entries as $entry) {
            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . htmlspecialchars($entry['loc'], ENT_QUOTES, 'UTF-8') . '</loc>' . "\n";
            if (! empty($entry['lastmod'])) {
                $xml .= '    <lastmod>' . htmlspecialchars($entry['lastmod'], ENT_QUOTES, 'UTF-8') . '</lastmod>' . "\n";
            }
            if (! empty($entry['alternates'])) {
                foreach ($entry['alternates'] as $lang => $altUrl) {
                    $xml .= '    <xhtml:link rel="alternate" hreflang="'
                        . htmlspecialchars((string) $lang, ENT_QUOTES, 'UTF-8')
                        . '" href="'
                        . htmlspecialchars((string) $altUrl, ENT_QUOTES, 'UTF-8')
                        . '"/>' . "\n";
                }
            }
            $xml .= '  </url>' . "\n";
        }

        $xml .= '</urlset>';

        $response = new WP_REST_Response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);

        return $response;
    }

    /**
     * @return array<int, array{loc: string, lastmod: string, type: string, id: int, alternates?: array<string, string>}>
     */
    private function collectSitemapEntries(): array
    {
        $entries = [];

        // Add home page
        $entries[] = [
            'loc' => function_exists('home_url') ? home_url('/') : 'https://example.com/',
            'lastmod' => gmdate('Y-m-d\TH:i:sP'),
            'type' => 'home',
            'id' => 0,
        ];

        // Fetch posts and pages
        if (function_exists('get_posts')) {
            $postTypes = ['post', 'page'];

            $query = new \WP_Query([
                'post_type'              => $postTypes,
                'post_status'            => 'publish',
                'posts_per_page'         => 500,
                'no_found_rows'          => true,   // skip COUNT(*) — we don't paginate here
                'update_post_meta_cache' => false,   // sitemap only needs dates & permalinks
                'update_post_term_cache' => false,
            ]);

            foreach ($query->posts as $p) {
                if ($p instanceof \WP_Post) {
                    $entry = [
                        'loc'     => (string) get_permalink($p),
                        'lastmod' => (string) $p->post_date_gmt,
                        'type'    => (string) $p->post_type,
                        'id'      => (int) $p->ID,
                    ];

                    if ($this->multilingual->hasActiveProvider()) {
                        $translations = $this->multilingual->getPostTranslations((int) $p->ID);
                        $alternates = [];
                        foreach ($translations as $lang => $transId) {
                            $altPost = get_post($transId);
                            if ($altPost instanceof \WP_Post) {
                                $alternates[$lang] = (string) get_permalink($altPost);
                            }
                        }
                        if (! empty($alternates)) {
                            $entry['alternates'] = $alternates;
                        }
                    }

                    $entries[] = $entry;
                }
            }
        }

        return $entries;
    }
}
