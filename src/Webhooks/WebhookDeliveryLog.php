<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

use Blockshift\Settings\SettingsRepository;

final class WebhookDeliveryLog
{
    public function __construct(
        private readonly SettingsRepository $settings
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function record(
        string $event,
        string $url,
        int $responseCode,
        bool $success,
        int $attempt,
        ?string $error = null,
        array $context = []
    ): array {
        $entry = [
            'id' => $this->generateId(),
            'event' => $event,
            'url' => $url,
            'status' => $success ? 'delivered' : 'failed',
            'responseCode' => $responseCode,
            'attempt' => max(1, $attempt),
            'error' => $error,
            'context' => $context,
            'occurredAt' => gmdate(DATE_ATOM),
        ];

        if (! $this->settings->isEnabled('enable_webhook_log')) {
            return $entry;
        }

        $entries = $this->all();
        array_unshift($entries, $entry);

        $cap = SettingsRepository::DELIVERY_LOG_CAP;
        $retentionDays = max(1, (int) $this->settings->get('webhook_log_retention', 7));
        $cutoff = time() - ($retentionDays * DAY_IN_SECONDS);

        $entries = array_values(array_filter(
            $entries,
            static function (array $stored) use ($cutoff): bool {
                $timestamp = isset($stored['occurredAt'])
                    ? strtotime((string) $stored['occurredAt'])
                    : false;

                if ($timestamp === false) {
                    return true;
                }

                return $timestamp >= $cutoff;
            }
        ));

        if (count($entries) > $cap) {
            $entries = array_slice($entries, 0, $cap);
        }

        update_option(SettingsRepository::DELIVERY_LOG_OPTION, $entries, false);

        return $entry;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $entries = get_option(SettingsRepository::DELIVERY_LOG_OPTION, []);

        return is_array($entries) ? array_values($entries) : [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function recent(int $limit = 25): array
    {
        return array_slice($this->all(), 0, max(1, $limit));
    }

    public function clear(): void
    {
        delete_option(SettingsRepository::DELIVERY_LOG_OPTION);
    }

    public function countByStatus(): array
    {
        $entries = $this->all();
        $counts = [
            'delivered' => 0,
            'failed' => 0,
            'total' => count($entries),
        ];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $status = (string) ($entry['status'] ?? '');

            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }

        return $counts;
    }

    private function generateId(): string
    {
        try {
            $bytes = random_bytes(8);
        } catch (\Throwable) {
            $bytes = pack('NN', random_int(0, PHP_INT_MAX), random_int(0, PHP_INT_MAX));
        }

        return bin2hex($bytes);
    }
}
