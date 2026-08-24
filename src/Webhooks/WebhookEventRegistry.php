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
            'content_published' => function_exists('__') ? __('Content published', 'veloom') : 'Content published',
            'content_updated' => function_exists('__') ? __('Content updated', 'veloom') : 'Content updated',
            'content_deleted' => function_exists('__') ? __('Content deleted', 'veloom') : 'Content deleted',
            'menu_updated' => function_exists('__') ? __('Menus updated', 'veloom') : 'Menus updated',
            'settings_updated' => function_exists('__') ? __('Settings updated', 'veloom') : 'Settings updated',
            'seo_updated' => function_exists('__') ? __('SEO updated', 'veloom') : 'SEO updated',
        ];

        $events = array_merge($coreEvents, $this->customEvents);

        if (function_exists('apply_filters')) {
            return apply_filters('veloom/webhook_events', $events);
        }

        return $events;
    }
}
