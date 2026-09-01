<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Transformers\UserTransformer;
use WP_REST_Request;
use WP_User;

final class UsersController extends BaseController
{
    protected $namespace = 'veloom/v1';

    protected $rest_base = 'users';

    public function __construct(
        \Veloom\Settings\SettingsRepository $settings,
        \Veloom\Cache\CacheManager $cache,
        private readonly UserTransformer $transformer
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        \register_rest_route(
            $this->namespace,
            '/' . $this->rest_base,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'get_items'],
                    'permission_callback' => '__return_true',
                    'args' => $this->get_collection_params(),
                ],
            ]
        );

        \register_rest_route(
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
                    ],
                ],
            ]
        );
    }

    // Untyped to match WP_REST_Controller::get_items($request) (PHP 8.x compat).
    public function get_items($request)
    {
        $payload = $this->cache->remember(
            'users',
            $this->requestParams($request),
            $this->ttl(),
            function () use ($request): array {
                $perPage = min(50, max(1, (int) $request->get_param('per_page')));
                $page = max(1, (int) $request->get_param('page'));
                $userIds = $this->publicUserIds($request);
                $totalItems = count($userIds);
                $totalPages = $totalItems === 0 ? 0 : (int) ceil($totalItems / $perPage);
                $pageIds = array_slice($userIds, ($page - 1) * $perPage, $perPage);

                return [
                    'items' => array_values(
                        array_filter(
                            array_map(
                                fn (WP_User $user): ?array => $this->transformer->transform($user, $this->allowedPostTypes()),
                                $this->usersByIds($pageIds)
                            )
                        )
                    ),
                    'pagination' => [
                        'page' => $page,
                        'perPage' => $perPage,
                        'totalItems' => $totalItems,
                        'totalPages' => $totalPages,
                    ],
                ];
            }
        );

        return $this->respond($payload);
    }

    // Untyped to match WP_REST_Controller::get_item($request) (PHP 8.x compat).
    public function get_item($request)
    {
        $id = (int) $request->get_param('id');

        $payload = $this->cache->remember(
            'users',
            ['id' => $id],
            $this->ttl(),
            function () use ($id): array|\WP_Error {
                $user = \get_user_by('id', $id);

                if (! $user instanceof WP_User || ! $this->isPublicUser($id)) {
                    return $this->error('user_not_found', 'The requested user does not exist.', 404);
                }

                $item = $this->transformer->transform($user, $this->allowedPostTypes());

                if ($item === null) {
                    return $this->error('user_not_found', 'The requested user does not exist.', 404);
                }

                return [
                    'item' => $item,
                ];
            }
        );

        return $payload instanceof \WP_Error ? $payload : $this->respond($payload);
    }

    public function get_collection_params(): array
    {
        return [
            'page' => [
                'type' => 'integer',
                'default' => 1,
            ],
            'per_page' => [
                'type' => 'integer',
                'default' => 10,
            ],
            'search' => [
                'type' => 'string',
            ],
            'role' => [
                'type' => 'string',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function allowedPostTypes(): array
    {
        $types = [];

        if ($this->settings->isEnabled('enable_posts')) {
            $types[] = 'post';
        }

        if ($this->settings->isEnabled('enable_pages')) {
            $types[] = 'page';
        }

        if ($this->settings->isEnabled('enable_custom_post_types')) {
            $selectedTypes = $this->settings->get('exposed_post_types', ['post']);
            $selectedTypes = is_array($selectedTypes) ? $selectedTypes : ['post'];

            foreach ($selectedTypes as $selectedType) {
                $types[] = (string) $selectedType;
            }
        }

        return array_values(array_unique($types));
    }

    /**
     * @return array<int, int>
     */
    private function publicUserIds(WP_REST_Request $request): array
    {
        $search = \sanitize_text_field((string) $request->get_param('search'));
        $role = \sanitize_key((string) $request->get_param('role'));
        $queryArgs = [
            'fields' => 'ID',
        ];

        if ($search !== '') {
            $queryArgs['search'] = '*' . $search . '*';
            $queryArgs['search_columns'] = ['display_name', 'user_login', 'user_nicename'];
        }

        if ($role !== '') {
            $queryArgs['role__in'] = [$role];
        }

        $rawIds = \get_users($queryArgs);
        $userIds = \array_map('intval', \is_array($rawIds) ? $rawIds : []);
        $allowedPostTypes = $this->allowedPostTypes();

        if ($userIds === [] || $allowedPostTypes === []) {
            return [];
        }

        if (\function_exists('count_many_users_posts')) {
            $counts = \count_many_users_posts($userIds, $allowedPostTypes, true);

            return array_values(
                array_filter(
                    $userIds,
                    static fn (int $userId): bool => ((int) ($counts[$userId] ?? 0)) > 0
                )
            );
        }

        return array_values(
            array_filter(
                $userIds,
                fn (int $userId): bool => $this->isPublicUser($userId)
            )
        );
    }

    private function isPublicUser(int $userId): bool
    {
        $allowedPostTypes = $this->allowedPostTypes();

        if ($allowedPostTypes === [] || ! \function_exists('count_user_posts')) {
            return false;
        }

        return (int) \count_user_posts($userId, $allowedPostTypes, true) > 0;
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, WP_User>
     */
    private function usersByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $users = \get_users(
            [
                'include' => $ids,
                'orderby' => 'include',
            ]
        );

        return array_values(
            array_filter(
                $users,
                static fn (mixed $user): bool => $user instanceof WP_User
            )
        );
    }
}
