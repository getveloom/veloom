<?php

declare(strict_types=1);

namespace Blockshift\Transformers;

use WP_User;

final class UserTransformer
{
    /**
     * @param WP_User|int $user
     * @param array<int, string> $allowedPostTypes
     * @return array<string, mixed>|null
     */
    public function transform(WP_User|int $user, array $allowedPostTypes = ['post', 'page']): ?array
    {
        $userObject = $user instanceof WP_User ? $user : \get_user_by('id', (int) $user);

        if (! $userObject instanceof WP_User) {
            return null;
        }

        return \apply_filters(
            'blockshift/transform_user',
            [
                'id' => (int) $userObject->ID,
                'slug' => (string) $userObject->user_nicename,
                'name' => (string) $userObject->display_name,
                'description' => (string) \get_user_meta((int) $userObject->ID, 'description', true),
                'avatar' => \function_exists('get_avatar_url')
                    ? (string) \get_avatar_url((int) $userObject->ID, ['size' => 96])
                    : '',
                'url' => \function_exists('get_author_posts_url')
                    ? (string) \get_author_posts_url((int) $userObject->ID, (string) $userObject->user_nicename)
                    : '',
                'contentCount' => \function_exists('count_user_posts')
                    ? (int) \count_user_posts((int) $userObject->ID, $allowedPostTypes, true)
                    : 0,
            ],
            $userObject
        );
    }
}
