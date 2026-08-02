<?php

declare(strict_types=1);

namespace TypeBlock\Auth;

/**
 * Defines all available permission scopes for TypeBlock API tokens.
 *
 * Scopes follow a resource:action convention. Tokens carry a list of
 * granted scopes; routes declare which scope(s) they require.
 *
 * Wildcard scope `*` grants all permissions (admin tokens only).
 */
final class TokenScope
{
    public const READ_POSTS      = 'read:posts';
    public const READ_PAGES      = 'read:pages';
    public const READ_DRAFTS     = 'read:drafts';
    public const READ_MEDIA      = 'read:media';
    public const READ_USERS      = 'read:users';
    public const READ_TAXONOMIES = 'read:taxonomies';
    public const READ_MENUS      = 'read:menus';
    public const READ_ROUTES     = 'read:routes';
    public const READ_SITE       = 'read:site';
    public const READ_SEO        = 'read:seo';
    public const READ_WEBHOOKS   = 'read:webhooks';
    public const MANAGE_WEBHOOKS = 'manage:webhooks';
    public const EXPORT_SDK      = 'export:sdk';
    public const EXPORT_OPENAPI  = 'export:openapi';
    public const ADMIN           = 'admin';
    public const WILDCARD        = '*';

    /** @var array<int, string> */
    public const ALL = [
        self::READ_POSTS,
        self::READ_PAGES,
        self::READ_DRAFTS,
        self::READ_MEDIA,
        self::READ_USERS,
        self::READ_TAXONOMIES,
        self::READ_MENUS,
        self::READ_ROUTES,
        self::READ_SITE,
        self::READ_SEO,
        self::READ_WEBHOOKS,
        self::MANAGE_WEBHOOKS,
        self::EXPORT_SDK,
        self::EXPORT_OPENAPI,
        self::ADMIN,
        self::WILDCARD,
    ];

    /** @var array<int, string> Scopes granted to read-only frontend tokens. */
    public const FRONTEND_READONLY = [
        self::READ_POSTS,
        self::READ_PAGES,
        self::READ_MEDIA,
        self::READ_USERS,
        self::READ_TAXONOMIES,
        self::READ_MENUS,
        self::READ_ROUTES,
        self::READ_SITE,
        self::READ_SEO,
    ];

    /** @var array<int, string> Scopes granted to CI/export pipeline tokens. */
    public const CI_EXPORT = [
        self::READ_POSTS,
        self::READ_PAGES,
        self::EXPORT_SDK,
        self::EXPORT_OPENAPI,
    ];

    public static function isValid(string $scope): bool
    {
        return in_array($scope, self::ALL, true);
    }

    /**
     * @param  array<int, string> $grantedScopes
     */
    public static function isGranted(string $required, array $grantedScopes): bool
    {
        if (in_array(self::WILDCARD, $grantedScopes, true)) {
            return true;
        }

        if (in_array(self::ADMIN, $grantedScopes, true)) {
            return true;
        }

        return in_array($required, $grantedScopes, true);
    }
}
