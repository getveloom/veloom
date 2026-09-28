<?php

declare(strict_types=1);

namespace Veloom\Editorial;

use Veloom\Realtime\RealtimeEvent;
use Veloom\Realtime\RealtimeManager;

/**
 * Live Collaboration Engine (Phase 31) — concurrent multi-user editing.
 *
 * Provides the server-side state for real-time collaborative editing of a
 * post, driven entirely through the REST API + the existing SSE stream (no
 * separate socket server required):
 *
 *   - Presence: who is currently viewing/editing a post, with their cursor
 *     position and the field/block they are focused on. Stale participants
 *     (no heartbeat within the TTL) are pruned automatically.
 *   - Edits: block-level last-writer-wins for Gutenberg block content, with an
 *     optimistic version guard so a stale client is told to reconcile. Text
 *     fields (title, excerpt, ACF text) use the same versioned last-writer-wins
 *     at field granularity.
 *   - Term selection: a CRDT-lite add/remove set so multiple editors can change
 *     taxonomy terms simultaneously and converge without conflicts.
 *   - History: an append-only, keystroke/operation-level audit trail with
 *     author + timestamp, exposed paginated.
 *
 * All state lives in post meta (no extra tables), mirroring the Phase 21
 * editorial-comments storage model. Each applied edit is broadcast on the
 * post's SSE channel so other participants update live.
 */
final class CollaborativeEditingSession
{
    /** Post meta: current presence map (userId => participant record). */
    public const PRESENCE_META_KEY = '_veloom_presence';

    /** Post meta: append-only operation history (ring buffer). */
    public const HISTORY_META_KEY = '_veloom_edit_history';

    /** Post meta: monotonic edit version per post. */
    public const VERSION_META_KEY = '_veloom_edit_version';

    /** Seconds without a heartbeat before a participant is considered gone. */
    public const PRESENCE_TTL = 45;

    /** Maximum operations retained in the history ring buffer. */
    public const HISTORY_LIMIT = 500;

    public function __construct(
        private readonly ?RealtimeManager $realtimeManager = null,
    ) {
    }

    // ------------------------------------------------------------------
    // Presence
    // ------------------------------------------------------------------

    /**
     * Register or refresh a participant's presence (join + heartbeat).
     *
     * @param array<string, mixed> $cursor Opaque cursor position (e.g. block id + offset).
     * @return array<int, array<string, mixed>> The active participant list.
     */
    public function heartbeat(int $postId, int $userId, string $displayName, array $cursor = []): array
    {
        $presence = $this->loadPresence($postId);

        $presence[(string) $userId] = [
            'userId'      => $userId,
            'displayName' => $displayName,
            'cursor'      => $cursor,
            'lastSeen'    => time(),
        ];

        $presence = $this->prune($presence);
        $this->savePresence($postId, $presence);

        $this->broadcast($postId, 'editorial.presence', [
            'postId'       => $postId,
            'participants' => $this->publicPresence($presence),
        ]);

        return $this->publicPresence($presence);
    }

    /**
     * Remove a participant (explicit leave).
     *
     * @return array<int, array<string, mixed>> The remaining active participants.
     */
    public function leave(int $postId, int $userId): array
    {
        $presence = $this->loadPresence($postId);
        unset($presence[$userId]);
        $presence = $this->prune($presence);
        $this->savePresence($postId, $presence);

        $this->broadcast($postId, 'editorial.presence', [
            'postId'       => $postId,
            'participants' => $this->publicPresence($presence),
        ]);

        return $this->publicPresence($presence);
    }

    /**
     * The currently active participants (stale entries pruned).
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeParticipants(int $postId): array
    {
        $presence = $this->prune($this->loadPresence($postId));
        $this->savePresence($postId, $presence);

        return $this->publicPresence($presence);
    }

    // ------------------------------------------------------------------
    // Edits (block-level / field-level last-writer-wins)
    // ------------------------------------------------------------------

    /**
     * Apply a single edit operation under optimistic concurrency control.
     *
     * The client sends the version it based its edit on. If that matches the
     * server's current version, the edit is accepted, the version is bumped,
     * and the op is appended to history. If it is stale, the edit is rejected
     * with the current version so the client can reconcile (last-writer-wins is
     * still available by re-submitting with the returned version).
     *
     * @param array<string, mixed> $op {
     *     target: 'block'|'title'|'excerpt'|'field',
     *     path:   string  (block clientId or field key),
     *     value:  mixed,
     *     baseVersion: int
     * }
     * @return array<string, mixed> { accepted, version, conflict?, op? }
     */
    public function applyEdit(int $postId, int $userId, string $displayName, array $op): array
    {
        $currentVersion = $this->version($postId);
        $baseVersion    = (int) ($op['baseVersion'] ?? $currentVersion);

        $target = (string) ($op['target'] ?? 'block');
        $path   = (string) ($op['path'] ?? '');

        $allowedTargets = ['block', 'title', 'excerpt', 'field'];
        if (! in_array($target, $allowedTargets, true) || $path === '') {
            return ['accepted' => false, 'version' => $currentVersion, 'error' => 'invalid_op'];
        }

        // Optimistic concurrency: reject stale writes so the client reconciles.
        if ($baseVersion < $currentVersion) {
            return [
                'accepted' => false,
                'conflict' => true,
                'version'  => $currentVersion,
            ];
        }

        $newVersion = $currentVersion + 1;
        $this->setVersion($postId, $newVersion);

        $record = [
            'version'     => $newVersion,
            'target'      => $target,
            'path'        => $path,
            'value'       => $op['value'] ?? null,
            'userId'      => $userId,
            'displayName' => $displayName,
            'timestamp'   => time(),
        ];

        $this->appendHistory($postId, $record);

        $this->broadcast($postId, 'editorial.edit', [
            'postId'  => $postId,
            'version' => $newVersion,
            'target'  => $target,
            'path'    => $path,
            'userId'  => $userId,
        ]);

        return [
            'accepted' => true,
            'version'  => $newVersion,
            'op'       => $record,
        ];
    }

    /**
     * CRDT-lite taxonomy term selection: apply add/remove sets against the
     * current selection and converge. Concurrent add+remove of the same term
     * resolves to removal (remove wins), which is the safe default for
     * publishing (a term only stays if no editor removed it this round).
     *
     * @param array<int, int> $add
     * @param array<int, int> $remove
     * @param array<int, int> $current Current selection (term IDs).
     * @return array<int, int> The converged selection.
     */
    public function mergeTermSelection(array $add, array $remove, array $current): array
    {
        $add     = array_map('intval', $add);
        $remove  = array_map('intval', $remove);
        $current = array_map('intval', $current);

        $merged = array_values(array_unique(array_merge($current, $add)));

        // Remove wins over concurrent add.
        $merged = array_values(array_filter($merged, static fn (int $id): bool => ! in_array($id, $remove, true)));

        sort($merged);

        return $merged;
    }

    // ------------------------------------------------------------------
    // History
    // ------------------------------------------------------------------

    /**
     * Paginated operation history for a post, newest first.
     *
     * @return array<string, mixed> { total, page, perPage, items }
     */
    public function history(int $postId, int $page = 1, int $perPage = 50): array
    {
        $history = array_reverse($this->loadHistory($postId));
        $total   = count($history);

        $page    = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        $offset  = ($page - 1) * $perPage;

        return [
            'total'   => $total,
            'page'    => $page,
            'perPage' => $perPage,
            'items'   => array_slice($history, $offset, $perPage),
        ];
    }

    public function version(int $postId): int
    {
        return (int) get_post_meta($postId, self::VERSION_META_KEY, true);
    }

    // ------------------------------------------------------------------
    // Storage helpers
    // ------------------------------------------------------------------

    /** @return array<string, array<string, mixed>> */
    private function loadPresence(int $postId): array
    {
        $raw = get_post_meta($postId, self::PRESENCE_META_KEY, true);

        return is_array($raw) ? $raw : [];
    }

    /** @param array<string, array<string, mixed>> $presence */
    private function savePresence(int $postId, array $presence): void
    {
        update_post_meta($postId, self::PRESENCE_META_KEY, $presence);
    }

    /**
     * Drop participants whose last heartbeat is older than the TTL.
     *
     * @param array<int|string, array<string, mixed>> $presence
     * @return array<string, array<string, mixed>>
     */
    private function prune(array $presence): array
    {
        $cutoff = time() - self::PRESENCE_TTL;

        /** @var array<string, array<string, mixed>> $filtered */
        $filtered = array_filter(
            $presence,
            static fn ($p): bool => is_array($p) && (int) ($p['lastSeen'] ?? 0) >= $cutoff
        );

        return $filtered;
    }

    /**
     * @param array<string, array<string, mixed>> $presence
     * @return array<int, array<string, mixed>>
     */
    private function publicPresence(array $presence): array
    {
        return array_values($presence);
    }

    private function setVersion(int $postId, int $version): void
    {
        update_post_meta($postId, self::VERSION_META_KEY, $version);
    }

    /** @return array<int, array<string, mixed>> */
    private function loadHistory(int $postId): array
    {
        $raw = get_post_meta($postId, self::HISTORY_META_KEY, true);

        return is_array($raw) ? $raw : [];
    }

    /** @param array<string, mixed> $record */
    private function appendHistory(int $postId, array $record): void
    {
        $history   = $this->loadHistory($postId);
        $history[] = $record;

        // Ring buffer: keep only the most recent HISTORY_LIMIT ops.
        if (count($history) > self::HISTORY_LIMIT) {
            $history = array_slice($history, -self::HISTORY_LIMIT);
        }

        update_post_meta($postId, self::HISTORY_META_KEY, $history);
    }

    /**
     * Broadcast a collaboration event on the post's SSE channel (best-effort).
     *
     * @param array<string, mixed> $payload
     */
    private function broadcast(int $postId, string $type, array $payload): void
    {
        if ($this->realtimeManager === null) {
            return;
        }

        $this->realtimeManager->enqueue(
            RealtimeManager::channelForPost($postId),
            RealtimeEvent::make($type, $payload),
        );
    }
}
