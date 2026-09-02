<?php

declare(strict_types=1);

namespace Veloom\Editorial;

/**
 * Live Collaboration Engine (Phase 31) — inline content annotations.
 *
 * Editors can highlight any text range in any text field and attach a comment.
 * Annotations are stored in post meta (no extra tables) and carry the field
 * they target plus the character range, so a frontend can re-anchor the
 * highlight. They are exposed both through dedicated endpoints and as an
 * `_annotations` sidecar on the post payload (via the `veloom/transform_post`
 * filter) so a preview UI gets them in the same request as the content.
 *
 * Lifecycle states: open → resolved → archived.
 */
final class AnnotationEngine
{
    /** Post meta key storing the annotation list. */
    public const META_KEY = '_veloom_annotations';

    public const STATE_OPEN     = 'open';
    public const STATE_RESOLVED = 'resolved';
    public const STATE_ARCHIVED = 'archived';

    /**
     * All annotations for a post, optionally filtered by state.
     *
     * @param string $state 'all'|'open'|'resolved'|'archived'
     * @return array<int, array<string, mixed>>
     */
    public function forPost(int $postId, string $state = 'all'): array
    {
        $annotations = $this->load($postId);

        if ($state === 'all') {
            return array_values($annotations);
        }

        return array_values(array_filter(
            $annotations,
            static fn (array $a): bool => ($a['state'] ?? self::STATE_OPEN) === $state
        ));
    }

    /**
     * Create an annotation anchored to a text range in a field.
     *
     * @param array<string, mixed> $data {
     *     field: string  (e.g. 'title', 'content', an ACF key),
     *     start: int,     end: int,
     *     quote: string  (the highlighted text, for re-anchoring),
     *     body:  string  (the comment)
     * }
     * @return array<string, mixed> The created annotation.
     */
    public function create(int $postId, int $authorId, string $authorName, array $data): array
    {
        $annotation = [
            'id'         => $this->generateUuid(),
            'postId'     => $postId,
            'field'      => (string) ($data['field'] ?? 'content'),
            'range'      => [
                'start' => max(0, (int) ($data['start'] ?? 0)),
                'end'   => max(0, (int) ($data['end'] ?? 0)),
            ],
            'quote'      => (string) ($data['quote'] ?? ''),
            'body'       => (string) ($data['body'] ?? ''),
            'state'      => self::STATE_OPEN,
            'authorId'   => $authorId,
            'author'     => $authorName,
            'createdAt'  => gmdate('c'),
        ];

        $annotations   = $this->load($postId);
        $annotations[] = $annotation;
        $this->save($postId, $annotations);

        /**
         * Fires when an annotation is created. Default behaviour (wired in
         * BootstrapPremium) emails the post author.
         *
         * @param array<string, mixed> $annotation
         * @param int                  $postId
         */
        if (function_exists('do_action')) {
            do_action('veloom/annotation_notify', $annotation, $postId);
        }

        return $annotation;
    }

    /**
     * Transition an annotation to a new lifecycle state.
     *
     * @return array<string, mixed>|null The updated annotation, or null if not found.
     */
    public function setState(int $postId, string $annotationId, string $state): ?array
    {
        $allowed = [self::STATE_OPEN, self::STATE_RESOLVED, self::STATE_ARCHIVED];
        if (! in_array($state, $allowed, true)) {
            return null;
        }

        $annotations = $this->load($postId);
        $updated     = null;

        foreach ($annotations as &$annotation) {
            if (($annotation['id'] ?? '') === $annotationId) {
                $annotation['state']     = $state;
                $annotation['updatedAt'] = gmdate('c');
                $updated                 = $annotation;
                break;
            }
        }
        unset($annotation);

        if ($updated === null) {
            return null;
        }

        $this->save($postId, $annotations);

        return $updated;
    }

    /**
     * The `_annotations` sidecar for a post payload: open + resolved
     * annotations (archived are hidden), keyed for easy front-end anchoring.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sidecar(int $postId): array
    {
        return array_values(array_filter(
            $this->load($postId),
            static fn (array $a): bool => ($a['state'] ?? self::STATE_OPEN) !== self::STATE_ARCHIVED
        ));
    }

    // ------------------------------------------------------------------
    // Storage helpers
    // ------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function load(int $postId): array
    {
        $raw = get_post_meta($postId, self::META_KEY, true);

        return is_array($raw) ? $raw : [];
    }

    /** @param array<int, array<string, mixed>> $annotations */
    private function save(int $postId, array $annotations): void
    {
        update_post_meta($postId, self::META_KEY, $annotations);
    }

    private function generateUuid(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
