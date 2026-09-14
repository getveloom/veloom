<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Preview\PreviewManager;
use Veloom\Transformers\PageTransformer;
use Veloom\Transformers\PostTransformer;
use WP_Post;
use WP_REST_Request;

final class PreviewController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'preview';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly PreviewManager $previewManager,
        private readonly PostTransformer $postTransformer,
        private readonly PageTransformer $pageTransformer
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
                    'methods' => 'GET',
                    'callback' => [$this, 'get_item'],
                    'permission_callback' => '__return_true',
                    'args' => [
                        'id' => [
                            'type' => 'integer',
                            'required' => true,
                        ],
                        'token' => [
                            'type' => 'string',
                            'required' => true,
                        ],
                    ],
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        if (! $this->settings->isEnabled('enable_preview')) {
            return $this->error('preview_disabled', 'Preview mode is disabled.', 404);
        }

        $postId = (int) $request->get_param('id');
        $token = sanitize_text_field((string) $request->get_param('token'));

        $previewToken = $this->previewManager->inspectToken($postId, $token);

        if ($previewToken === null) {
            return $this->error('invalid_preview_token', 'The preview token is invalid or has expired.', 401);
        }

        $post = get_post($postId);

        if (! $post instanceof WP_Post || ! $this->isPreviewable($post)) {
            return $this->error('preview_not_found', 'The requested preview item does not exist.', 404);
        }

        return $this->respond(
            [
                'item' => $post->post_type === 'page'
                    ? $this->pageTransformer->transform($post)
                    : $this->postTransformer->transform($post),
                'preview' => [
                    'tokenValid' => true,
                    'expires' => gmdate(DATE_ATOM, (int) $previewToken['exp']),
                ],
            ]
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
