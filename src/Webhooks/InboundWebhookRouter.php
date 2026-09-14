<?php

declare(strict_types=1);

namespace Veloom\Webhooks;

use Veloom\Settings\SettingsRepository;

/**
 * InboundWebhookRouter — receives, verifies, and routes incoming webhooks from
 * external systems (e-commerce events, CRM updates, CI/CD status, etc.) to
 * WordPress actions.
 *
 * Each inbound subscription gets a unique, signed URL:
 *   POST /wp-json/veloom/v1/webhooks/inbound/{token}
 *
 * The `{token}` identifies the subscription. The incoming request body is
 * verified against an HMAC-SHA256 signature supplied in the
 * `X-Veloom-Signature` header (same scheme veloom uses for outbound webhooks).
 *
 * On successful delivery, WordPress fires:
 *   do_action('veloom/inbound_webhook', $event, $payload, $subscription)
 *
 * allowing integrations to respond without touching plugin code.
 *
 * Subscriptions are stored in `veloom_inbound_webhooks` WP option as an array
 * of subscription maps:
 *   [ token => [ 'token'=>…, 'label'=>…, 'secret'=>…, 'action'=>…, 'created_at'=>… ] ]
 */
final class InboundWebhookRouter
{
    private const OPTION_KEY   = 'veloom_inbound_webhooks';
    private const TOKEN_PREFIX = 'ibwh_';

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Subscription management
    // ------------------------------------------------------------------

    /**
     * Create a new inbound subscription.
     *
     * @param  string $label  Human-readable label (e.g. "Stripe payments").
     * @param  string $action Optional WordPress action slug to fire instead of
     *                        the default `veloom/inbound_webhook`. Useful when
     *                        a single integration only cares about one event
     *                        type and wants a dedicated action hook.
     * @return array{token: string, secret: string, url: string, label: string, action: string}
     */
    public function createSubscription(string $label, string $action = ''): array
    {
        $token  = self::TOKEN_PREFIX . bin2hex(random_bytes(20));
        $secret = bin2hex(random_bytes(32));

        $subscription = [
            'token'      => $token,
            'label'      => sanitize_text_field($label),
            'secret'     => $secret,
            'action'     => sanitize_key($action),
            'created_at' => gmdate('c'),
            'active'     => true,
        ];

        $subs          = $this->loadSubscriptions();
        $subs[$token]  = $subscription;
        $this->saveSubscriptions($subs);

        return [
            'token'  => $token,
            'secret' => $secret,
            'url'    => rest_url('veloom/v1/webhooks/inbound/' . $token),
            'label'  => $subscription['label'],
            'action' => $subscription['action'],
        ];
    }

    /**
     * Delete an inbound subscription by token.
     */
    public function deleteSubscription(string $token): bool
    {
        $subs = $this->loadSubscriptions();
        if (! isset($subs[$token])) {
            return false;
        }
        unset($subs[$token]);
        $this->saveSubscriptions($subs);
        return true;
    }

    /**
     * Return all inbound subscriptions (secrets redacted).
     *
     * @return array<string, array<string, mixed>>
     */
    public function listSubscriptions(): array
    {
        return array_map(
            static function (array $sub): array {
                $sub['secret'] = '***';
                $sub['url']    = rest_url('veloom/v1/webhooks/inbound/' . $sub['token']);
                return $sub;
            },
            $this->loadSubscriptions()
        );
    }

    // ------------------------------------------------------------------
    // Inbound delivery
    // ------------------------------------------------------------------

    /**
     * Process an inbound webhook delivery.
     *
     * Verifies the HMAC signature, resolves the subscription, decodes the body,
     * and fires `veloom/inbound_webhook` (or the subscription-specific action).
     *
     * @param  string $token     Subscription token from the URL path.
     * @param  string $rawBody   Raw request body (before JSON decode).
     * @param  string $signature Value of the `X-Veloom-Signature` header.
     * @param  string $event     Value of the `X-Veloom-Event` header (optional).
     * @return array{ok: bool, message: string}
     */
    public function receive(string $token, string $rawBody, string $signature, string $event = ''): array
    {
        $subs = $this->loadSubscriptions();

        if (! isset($subs[$token])) {
            return ['ok' => false, 'message' => 'Unknown subscription token.'];
        }

        $subscription = $subs[$token];

        if (empty($subscription['active'])) {
            return ['ok' => false, 'message' => 'Subscription is inactive.'];
        }

        // Verify HMAC-SHA256 signature.
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, (string) $subscription['secret']);
        if (! hash_equals($expected, $signature)) {
            do_action('veloom/inbound_webhook_rejected', $token, $event);
            return ['ok' => false, 'message' => 'Signature verification failed.'];
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            $payload = ['raw' => $rawBody];
        }

        $hookName = ($subscription['action'] !== '') ? $subscription['action'] : 'veloom/inbound_webhook';

        /**
         * Fires when an inbound webhook is successfully received and verified.
         *
         * @param string               $event        The event name from X-Veloom-Event (may be empty).
         * @param array<string, mixed> $payload      Decoded JSON body.
         * @param array<string, mixed> $subscription The matched subscription (secret redacted).
         */
        do_action($hookName, $event, $payload, array_merge($subscription, ['secret' => '***']));

        return ['ok' => true, 'message' => 'Received.'];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadSubscriptions(): array
    {
        $data = get_option(self::OPTION_KEY, []);
        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, array<string, mixed>> $subscriptions
     */
    private function saveSubscriptions(array $subscriptions): void
    {
        update_option(self::OPTION_KEY, $subscriptions, false);
    }
}
