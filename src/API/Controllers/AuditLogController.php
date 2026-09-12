<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\Auth\AuditLog;
use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * AuditLogController — paginated REST access to the veloom audit log.
 *
 * GET /veloom/v1/audit-log
 *   Returns a page of audit-log entries in reverse-chronological order.
 *   Uses cursor-based pagination via the `before` parameter (ISO 8601
 *   timestamp or Unix epoch) so large logs never suffer the "skipping rows"
 *   problem of OFFSET-based pagination.
 *
 *   Query params:
 *     limit  int     Max entries per page (1–500, default 100).
 *     before string  Exclusive upper-bound cursor. Set to the `created_at`
 *                    of the last entry in the current page to get the next page.
 *
 *   Response:
 *   {
 *     "entries":   [...],
 *     "count":     50,
 *     "total":     12345,
 *     "nextCursor": "2026-08-10 14:22:03"  // null on last page
 *   }
 *
 * Requires admin scope (manage_options or bearer token with admin scope).
 */
final class AuditLogController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly AuditLog $auditLog,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        register_rest_route($base, '/audit-log', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'index'],
            'permission_callback' => $this->authenticator?->maybeRequire('admin') ?? [$this, 'authorizeAdmin'],
            'args'                => [
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 100,
                    'minimum'           => 1,
                    'maximum'           => 500,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Number of entries per page (1–500).',
                ],
                'before' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Cursor: return entries created strictly before this ISO 8601 datetime or Unix timestamp.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handler
    // ------------------------------------------------------------------

    /**
     * GET /audit-log
     *
     * Returns a cursor-paginated page of audit log entries.
     */
    public function index(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        if (! $this->settings->isEnabled('enable_audit_log')) {
            return $this->error('veloom_audit_log_disabled', 'The audit log is not enabled.', 403);
        }

        $limit  = max(1, min(500, (int) ($request->get_param('limit') ?? 100)));
        $before = sanitize_text_field((string) ($request->get_param('before') ?? ''));

        $entries = $this->auditLog->recentBefore($limit, $before !== '' ? $before : null);

        // Strip integrity fields — internal tamper detection, not for consumers.
        $entries = array_map(static function (array $row): array {
            unset($row['integrity']);
            return $row;
        }, $entries);

        // Compute next cursor: the `created_at` of the last entry in this page.
        $nextCursor = null;
        if (count($entries) === $limit) {
            $last = end($entries);
            $nextCursor = $last['created_at'] ?? null;
        }

        return $this->respond([
            'entries'    => $entries,
            'count'      => count($entries),
            'total'      => $this->auditLog->count(),
            'nextCursor' => $nextCursor,
        ]);
    }

    // ------------------------------------------------------------------
    // Fallback permission callback
    // ------------------------------------------------------------------

    public function authorizeAdmin(): bool
    {
        return function_exists('current_user_can') && current_user_can('manage_options');
    }
}
