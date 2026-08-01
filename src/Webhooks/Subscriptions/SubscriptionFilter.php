<?php

declare(strict_types=1);

namespace Blockshift\Webhooks\Subscriptions;

/**
 * Filters a list of subscriptions against a content context.
 *
 * Applies post-type, taxonomy-term, and author filters before handing off
 * to ConditionalDeliveryEvaluator for arbitrary condition evaluation.
 */
final class SubscriptionFilter
{
    /**
     * @param array<int, WebhookSubscription> $subscriptions
     * @param array<string, mixed>            $context
     * @return array<int, WebhookSubscription>
     */
    public function filter(array $subscriptions, string $event, array $context): array
    {
        $filtered = [];

        foreach ($subscriptions as $subscription) {
            if (! $subscription->active || ! $subscription->listensTo($event)) {
                continue;
            }

            if (! $this->matchesPostType($subscription, $context)) {
                continue;
            }

            if (! $this->matchesAuthor($subscription, $context)) {
                continue;
            }

            if (! $this->matchesTaxonomyTerms($subscription, $context)) {
                continue;
            }

            $filtered[] = $subscription;
        }

        return array_values($filtered);
    }

    /** @param array<string, mixed> $context */
    private function matchesPostType(WebhookSubscription $sub, array $context): bool
    {
        if ($sub->postTypes === []) {
            return true; // No restriction.
        }

        $postType = (string) ($context['resource']['post_type']
            ?? $context['resource']['type']
            ?? '');

        return in_array($postType, $sub->postTypes, true);
    }

    /** @param array<string, mixed> $context */
    private function matchesAuthor(WebhookSubscription $sub, array $context): bool
    {
        if ($sub->authorId === null) {
            return true;
        }

        $authorId = (int) ($context['resource']['author_id']
            ?? $context['resource']['author']
            ?? 0);

        return $authorId === $sub->authorId;
    }

    /** @param array<string, mixed> $context */
    private function matchesTaxonomyTerms(WebhookSubscription $sub, array $context): bool
    {
        if ($sub->taxonomyTerms === []) {
            return true;
        }

        $terms = $context['resource']['terms'] ?? [];

        if (! is_array($terms) || $terms === []) {
            return false;
        }

        // Flatten term slugs from [taxonomy => [slug, ...], ...] or [slug, ...].
        $slugs = [];

        foreach ($terms as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $slug) {
                    $slugs[] = (string) $slug;
                }
            } else {
                $slugs[] = (string) $value;
            }
        }

        // At least one required term must appear in the content's term slugs.
        foreach ($sub->taxonomyTerms as $required) {
            if (in_array($required, $slugs, true)) {
                return true;
            }
        }

        return false;
    }
}
