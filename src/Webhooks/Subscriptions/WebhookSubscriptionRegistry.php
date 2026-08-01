<?php

declare(strict_types=1);

namespace Blockshift\Webhooks\Subscriptions;

use Blockshift\Settings\SettingsRepository;

/**
 * Stores and retrieves webhook subscriptions.
 *
 * Subscriptions are persisted in a WordPress option so they survive plugin
 * updates. A filter hook (`blockshift/webhook_subscriptions`) allows code to
 * add or modify subscriptions at runtime without touching the database.
 */
final class WebhookSubscriptionRegistry
{
    private const OPTION_KEY = 'blockshift_webhook_subscriptions';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * Return all active subscriptions for a given event.
     *
     * @return array<int, WebhookSubscription>
     */
    public function forEvent(string $event): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (WebhookSubscription $s): bool => $s->active && $s->listensTo($event),
        ));
    }

    /**
     * Return all registered subscriptions (active and inactive).
     *
     * @return array<int, WebhookSubscription>
     */
    public function all(): array
    {
        $raw = get_option(self::OPTION_KEY, []);
        $raw = is_array($raw) ? $raw : [];

        // Allow code-based subscription injection.
        $raw = (array) apply_filters('blockshift/webhook_subscriptions', $raw);

        $subscriptions = [];

        foreach ($raw as $item) {
            if (! is_array($item)) {
                continue;
            }

            try {
                $subscriptions[] = WebhookSubscription::fromArray($item);
            } catch (\Throwable) {
                // Skip malformed entries.
            }
        }

        return $subscriptions;
    }

    public function save(WebhookSubscription $subscription): void
    {
        $all  = $this->all();
        $data = [];

        $replaced = false;

        foreach ($all as $existing) {
            if ($existing->id === $subscription->id) {
                $data[]   = $subscription->toArray();
                $replaced = true;
            } else {
                $data[] = $existing->toArray();
            }
        }

        if (! $replaced) {
            $data[] = $subscription->toArray();
        }

        update_option(self::OPTION_KEY, $data, false);
    }

    public function delete(string $subscriptionId): void
    {
        $data = array_values(array_filter(
            array_map(
                static fn (WebhookSubscription $s): array => $s->toArray(),
                $this->all(),
            ),
            static fn (array $row): bool => $row['id'] !== $subscriptionId,
        ));

        update_option(self::OPTION_KEY, $data, false);
    }

    /**
     * Seed legacy endpoint configs as subscriptions so the registry is
     * backwards-compatible with pre-v0.7 installations.
     *
     * @return array<int, WebhookSubscription>
     */
    public function resolvedWithLegacyFallback(string $event): array
    {
        $subscriptions = $this->forEvent($event);

        if ($subscriptions !== []) {
            return $subscriptions;
        }

        // Fall back to flat endpoint list from SettingsRepository.
        $legacy = $this->settings->resolvedWebhookEndpoints();

        return array_values(array_map(
            static fn (array $ep): WebhookSubscription => WebhookSubscription::fromArray([
                'id'      => 'legacy_' . md5((string) ($ep['url'] ?? '')),
                'url'     => $ep['url'] ?? '',
                'secret'  => $ep['secret'] ?? '',
                'events'  => ['*'],
                'active'  => true,
            ]),
            $legacy,
        ));
    }
}
