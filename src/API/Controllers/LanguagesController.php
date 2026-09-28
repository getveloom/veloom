<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\Multilingual\MultilingualProviderRegistry;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;

final class LanguagesController extends BaseController
{
    protected $namespace = 'veloom/v1';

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

    public function getLanguages(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $cacheParts = ['languages', 'default' => $this->multilingual->getDefaultLanguage()];
        $cached     = $this->cache->get('site', $cacheParts);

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

        $this->cache->set('site', $cacheParts, $payload, $this->ttl(), ['site:collection']);

        return $this->respond($payload);
    }
}
