<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Cache\CacheManager;
use Veloom\GraphQL\GraphQLManager;
use Veloom\Settings\SettingsRepository;
use WP_REST_Request;

final class GraphQLController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'graphql';

    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly GraphQLManager $graphQLManager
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
                    'methods' => ['GET', 'POST'],
                    'callback' => [$this, 'handleQuery'],
                    'permission_callback' => [$this, 'checkPermission'],
                ],
            ]
        );
    }

    public function handleQuery(WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (! $this->settings->isEnabled('enable_graphql')) {
            return $this->error('graphql_disabled', __('GraphQL support is currently disabled.', 'veloom'), 403);
        }

        $jsonParams = $request->get_json_params();
        $query = (string) ($request->get_param('query') ?? $jsonParams['query'] ?? '');
        $variables = $request->get_param('variables') ?? $jsonParams['variables'] ?? [];
        $variables = is_array($variables) ? $variables : [];
        $queryId = (string) ($request->get_param('queryId') ?? $jsonParams['queryId'] ?? '');

        $result = $this->graphQLManager->execute($query, $variables, $queryId !== '' ? $queryId : null);

        return $this->respond($result);
    }

    public function checkPermission(WP_REST_Request $request): bool
    {
        return true;
    }
}
