<?php

declare(strict_types=1);

namespace Blockshift\Webhooks\Subscriptions;

/**
 * Value object representing a webhook subscription.
 *
 * A subscription ties a webhook endpoint to a specific set of events and
 * optional delivery conditions. When a WordPress content event fires, the
 * dispatcher runs each subscription through the ConditionalDeliveryEvaluator
 * before deciding whether to deliver to the endpoint.
 */
final class WebhookSubscription
{
    /**
     * @param string              $id             Unique subscription identifier.
     * @param string              $endpointUrl    Destination URL for delivery.
     * @param string              $secret         HMAC signing secret.
     * @param array<int, string>  $events         Event names this subscription listens to.
     * @param array<int, string>  $postTypes      Post types to filter by (empty = all).
     * @param array<int, string>  $taxonomyTerms  Slug list for taxonomy filtering (empty = all).
     * @param int|null            $authorId       Restrict to a specific author (null = all).
     * @param array<string, mixed> $conditions     Arbitrary key/value conditions evaluated by
     *                                             ConditionalDeliveryEvaluator.
     * @param bool                $active         Whether this subscription is currently active.
     * @param string              $previousSecret Outgoing transition secret for rotation.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $endpointUrl,
        public readonly string $secret,
        public readonly array $events,
        public readonly array $postTypes = [],
        public readonly array $taxonomyTerms = [],
        public readonly ?int $authorId = null,
        public readonly array $conditions = [],
        public readonly bool $active = true,
        public readonly string $previousSecret = '',
    ) {
    }

    /**
     * Build a subscription from a raw settings array.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id:             (string) ($data['id'] ?? uniqid('sub_', true)),
            endpointUrl:    (string) ($data['url'] ?? ''),
            secret:         (string) ($data['secret'] ?? ''),
            events:         array_values(array_map('strval', (array) ($data['events'] ?? []))),
            postTypes:      array_values(array_map('strval', (array) ($data['post_types'] ?? []))),
            taxonomyTerms:  array_values(array_map('strval', (array) ($data['taxonomy_terms'] ?? []))),
            authorId:       isset($data['author_id']) ? (int) $data['author_id'] : null,
            conditions:     is_array($data['conditions'] ?? null) ? $data['conditions'] : [],
            active:         (bool) ($data['active'] ?? true),
            previousSecret: (string) ($data['previous_secret'] ?? ''),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'url'             => $this->endpointUrl,
            'secret'          => $this->secret,
            'events'          => $this->events,
            'post_types'      => $this->postTypes,
            'taxonomy_terms'  => $this->taxonomyTerms,
            'author_id'       => $this->authorId,
            'conditions'      => $this->conditions,
            'active'          => $this->active,
            'previous_secret' => $this->previousSecret,
        ];
    }

    /** Whether this subscription listens to the given event name. */
    public function listensTo(string $event): bool
    {
        return in_array($event, $this->events, true)
            || in_array('*', $this->events, true);
    }
}
