<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Cache\CacheManager;
use Blockshift\Multilingual\MultilingualProviderRegistry;
use Blockshift\Settings\SettingsRepository;
use WP_REST_Request;

final class LanguagesController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'languages';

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
                    'callback' => [$this, 'getLanguages'],
                    'permission_callback' => '__return_true',
                ],
            ]
        );
    }

    public function getLanguages(WP_REST_Request $request)
    {
        $cacheKey = $this->cache->generateKey('languages', ['default' => $this->multilingual->getDefaultLanguage()]);
        $cached = $this->cache->get($cacheKey, 'site');

        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $activeProvider = $this->multilingual->getActiveProvider();

        $payload = [
            'multilingualEnabled' => $this->multilingual->hasActiveProvider(),
            'provider' => $activeProvider ? $activeProvider->getName() : null,
            'defaultLanguage' => $this->multilingual->getDefaultLanguage(),
            'languages' => $this->multilingual->getActiveLanguages(),
        ];

        $this->cache->set($cacheKey, $payload, 'site', $this->ttl(), ['site:collection']);

        return $this->respond($payload);
    }
}
