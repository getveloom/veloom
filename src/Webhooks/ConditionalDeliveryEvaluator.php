<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

use Blockshift\Webhooks\Subscriptions\WebhookSubscription;

/**
 * Evaluates arbitrary delivery conditions on a WebhookSubscription.
 *
 * Conditions are stored as an associative array on the subscription:
 *
 *   [
 *     'category'  => 'news',        // resource.terms must include slug 'news'
 *     'author_id' => 5,             // resource.author_id must equal 5
 *     'status'    => 'publish',     // resource.status must equal 'publish'
 *     '_custom'   => 'some_value',  // blockshift/webhook_condition_custom filter
 *   ]
 *
 * Built-in condition keys map directly to resource payload fields. Unknown
 * keys are passed to the `blockshift/webhook_condition_{$key}` filter so
 * third-party code can implement custom conditions without forking the class.
 *
 * All conditions in the array must pass (logical AND). An empty conditions
 * array always passes.
 */
final class ConditionalDeliveryEvaluator
{
    /**
     * @param array<string, mixed> $context  Full event context including 'resource', 'meta', etc.
     */
    public function passes(WebhookSubscription $subscription, array $context): bool
    {
        if ($subscription->conditions === []) {
            return true;
        }

        $resource = is_array($context['resource'] ?? null) ? $context['resource'] : [];

        foreach ($subscription->conditions as $key => $expected) {
            $key = (string) $key;

            if (! $this->evaluateCondition($key, $expected, $resource, $context)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $resource
     * @param array<string, mixed> $context
     */
    private function evaluateCondition(
        string $key,
        mixed $expected,
        array $resource,
        array $context
    ): bool {
        // category / tag term slug matching.
        if ($key === 'category' || $key === 'tag') {
            return $this->resourceHasTerm($resource, (string) $expected);
        }

        // Direct resource field comparison.
        if (array_key_exists($key, $resource)) {
            $actual = $resource[$key];

            // Array field: check if expected value is contained.
            if (is_array($actual)) {
                return in_array($expected, $actual, false);
            }

            // Scalar equality (loose — e.g. int 5 matches string "5").
            /** @phpstan-ignore-next-line */
            return $actual == $expected;
        }

        // Delegate unknown conditions to filter hooks.
        $result = apply_filters(
            "blockshift/webhook_condition_{$key}",
            null,
            $expected,
            $resource,
            $context
        );

        // If no filter handled it, fail-open (pass the condition) to avoid
        // silently blocking legitimate deliveries on misconfigured conditions.
        if ($result === null) {
            return (bool) apply_filters('blockshift/webhook_condition_unknown_pass', true, $key, $expected);
        }

        return (bool) $result;
    }

    /**
     * Check whether a resource carries a specific taxonomy term slug.
     *
     * @param array<string, mixed> $resource
     */
    private function resourceHasTerm(array $resource, string $slug): bool
    {
        $terms = $resource['terms'] ?? [];

        if (! is_array($terms)) {
            return false;
        }

        foreach ($terms as $value) {
            if (is_array($value)) {
                if (in_array($slug, $value, false)) {
                    return true;
                }
            } elseif ((string) $value === $slug) {
                return true;
            }
        }

        return false;
    }
}
