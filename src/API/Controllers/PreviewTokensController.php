<?php

declare(strict_types=1);

namespace Blockshift\API\Controllers;

use Blockshift\Preview\PreviewManager;
use WP_Post;
use WP_REST_Request;

final class PreviewTokensController extends BaseController
{
    protected $namespace = 'blockshift/v1';

    protected $rest_base = 'preview-tokens';

    public function __construct(
        \Blockshift\Settings\SettingsRepository $settings,
        \Blockshift\Cache\CacheManager $cache,
        private readonly PreviewManager $previewManager
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/(?P<id>\d+)',
            [
                [
                    'methods' => 'POST',
                    'callback' => [$this, 'create_item'],
                    'permission_callback' => $this->authenticator?->maybeRequire('preview_tokens') ?? '__return_true',
                    'args' => [
                        'id' => [
                            'type' => 'integer',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    public function create_item(WP_REST_Request $request)
    {
        if (! $this->settings->isEnabled('enable_preview')) {
            return $this->error('preview_disabled', 'Preview mode is disabled.', 404);
        }

        if (! $this->settings->isEnabled('enable_authentication')) {
            return $this->error('preview_token_auth_required', 'Authentication must be enabled to mint preview tokens.', 403);
        }

        $post = get_post((int) $request->get_param('id'));

        if (! $post instanceof WP_Post || ! $this->isPreviewable($post)) {
            return $this->error('preview_not_found', 'The requested preview item does not exist.', 404);
        }

        $token = $this->previewManager->createToken((int) $post->ID);

        return $this->respond(
            [
                'token' => $token['token'],
                'expiresAt' => $token['expiresAt'],
                'endpoint' => rest_url(sprintf('blockshift/v1/preview/%d', (int) $post->ID)),
            ],
            201
        );
    }

    private function isPreviewable(WP_Post $post): bool
    {
        if ($post->post_type === 'page') {
            return $this->settings->isEnabled('enable_pages');
        }

        $allowedTypes = $this->settings->get('exposed_post_types', ['post']);
        $allowedTypes = is_array($allowedTypes) ? $allowedTypes : ['post'];

        if (! $this->settings->isEnabled('enable_custom_post_types')) {
            $allowedTypes = ['post'];
        }

        return in_array($post->post_type, $allowedTypes, true);
    }
}
