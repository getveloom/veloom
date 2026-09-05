<?php

declare(strict_types=1);

namespace Veloom\Webhooks;

final class WebhookEventRegistry
{
    /** @var array<string, string> */
    private array $customEvents = [];

    public function register(string $event, string $label): void
    {
        $eventKey = sanitize_key($event);

        if ($eventKey !== '') {
            $this->customEvents[$eventKey] = $label;
        }
    }

    /**
     * @return array<string, string>
     */
    public function getAvailableEvents(): array
    {
        $coreEvents = [
            'content_published' => __('Content published', 'veloom'),
            'content_updated'   => __('Content updated', 'veloom'),
            'content_deleted'   => __('Content deleted', 'veloom'),
            'menu_updated'      => __('Menus updated', 'veloom'),
            'settings_updated'  => __('Settings updated', 'veloom'),
            'seo_updated'       => __('SEO updated', 'veloom'),
        ];

        $events = array_merge($coreEvents, $this->customEvents);

        return apply_filters('veloom/webhook_events', $events);
    }
}
