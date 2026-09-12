<?php

declare(strict_types=1);

namespace Veloom\Settings;

use Veloom\Auth\TokenManager;
use Veloom\Cache\CacheManager;
use Veloom\Preview\PreviewManager;
use Veloom\Webhooks\WebhookDeliveryLog;
use Veloom\Webhooks\WebhookDispatcher;

/**
 * Handles all veloom admin_post_* form submissions.
 *
 * FW-2 FIX — extracted from the monolithic SettingsPage.
 *
 * Responsible for all handle*() methods and their private transient helpers.
 * Every method checks nonces and capabilities, performs the action, then
 * redirects. No HTML is produced here.
 *
 * The public consume*() methods are intentionally on this class (not on
 * SettingsFormRenderer) because they represent read-once state produced by
 * a previous handler invocation. SettingsFormRenderer reads them when
 * composing the next page view.
 */
final class SettingsFormHandler
{
    public function __construct(
        private readonly TokenManager $tokenManager,
        private readonly PreviewManager $previewManager,
        private readonly WebhookDispatcher $webhookDispatcher,
        private readonly WebhookDeliveryLog $deliveryLog,
        private readonly CacheManager $cacheManager,
    ) {
    }

    // ------------------------------------------------------------------
    // Form action handlers
    // ------------------------------------------------------------------

    public function handleCreateToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }
        check_admin_referer('veloom_create_token');
        $name = sanitize_text_field(wp_unslash($_POST['token_name'] ?? ''));
        if ($name !== '') {
            $token = $this->tokenManager->createToken($name);
            set_transient($this->createdTokenTransientKey(), $token['plain_text'], MINUTE_IN_SECONDS * 10);
        }
        wp_safe_redirect(admin_url('admin.php?page=veloom-tokens'));
        exit;
    }

    public function handleRegeneratePreviewSecret(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }
        check_admin_referer('veloom_regenerate_preview_secret');
        $this->previewManager->regenerateSecret();
        wp_safe_redirect(admin_url('admin.php?page=veloom-tokens'));
        exit;
    }

    public function handleRevokeToken(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }
        $tokenId = sanitize_text_field(wp_unslash($_POST['token_id'] ?? ''));
        check_admin_referer('veloom_revoke_token_' . $tokenId);
        if ($tokenId !== '') {
            $this->tokenManager->revokeToken($tokenId);
        }
        wp_safe_redirect(admin_url('admin.php?page=veloom-tokens'));
        exit;
    }

    public function handleSendTestWebhook(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }
        check_admin_referer('veloom_send_test_webhook');
        $index     = max(0, (int) ($_POST['endpoint_index'] ?? 0));
        $endpoints = $this->webhookDispatcher->endpoints();
        $index     = min($index, max(0, count($endpoints) - 1));
        $endpoint  = $endpoints[$index] ?? null;
        $result    = ['success' => false, 'message' => __('No endpoint selected.', 'veloom')];
        if (is_array($endpoint)) {
            $success = $this->webhookDispatcher->ping($endpoint);
            $result  = [
                'success' => $success,
                'message' => $success
                    ? __('Test ping delivered successfully.', 'veloom')
                    : __('Test ping failed. Check the delivery log for details.', 'veloom'),
            ];
        }
        set_transient($this->testResultTransientKey(), $result, MINUTE_IN_SECONDS * 5);
        wp_safe_redirect(admin_url('admin.php?page=veloom-webhooks'));
        exit;
    }

    public function handleClearWebhookLog(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }
        check_admin_referer('veloom_clear_webhook_log');
        $this->deliveryLog->clear();
        set_transient($this->clearedFlagTransientKey(), 1, MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=veloom-webhooks'));
        exit;
    }

    public function handleFlushCache(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to manage veloom.', 'veloom'));
        }
        check_admin_referer('veloom_flush_cache');
        $this->cacheManager->flushAll();
        wp_safe_redirect(admin_url('admin.php?page=veloom-cache&flushed=1'));
        exit;
    }

    // ------------------------------------------------------------------
    // Read-once transient consumers (called by SettingsFormRenderer)
    // ------------------------------------------------------------------

    public function consumeCreatedToken(): ?string
    {
        $key   = $this->createdTokenTransientKey();
        $token = get_transient($key);
        if (! is_string($token) || $token === '') {
            return null;
        }
        delete_transient($key);
        return $token;
    }

    /**
     * @return array{success: bool, message: string}|null
     */
    public function consumeTestResult(): ?array
    {
        $key    = $this->testResultTransientKey();
        $result = get_transient($key);
        if (! is_array($result)) {
            return null;
        }
        delete_transient($key);
        return [
            'success' => (bool) ($result['success'] ?? false),
            'message' => (string) ($result['message'] ?? ''),
        ];
    }

    public function consumeClearedFlag(): bool
    {
        $key  = $this->clearedFlagTransientKey();
        $flag = get_transient($key);
        if ($flag === false) {
            return false;
        }
        delete_transient($key);
        return true;
    }

    // ------------------------------------------------------------------
    // Transient key helpers
    // ------------------------------------------------------------------

    private function createdTokenTransientKey(): string
    {
        return 'veloom_created_token_' . get_current_user_id();
    }

    private function testResultTransientKey(): string
    {
        return 'veloom_webhook_test_result_' . get_current_user_id();
    }

    private function clearedFlagTransientKey(): string
    {
        return 'veloom_webhook_log_cleared_' . get_current_user_id();
    }
}
