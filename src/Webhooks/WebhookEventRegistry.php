<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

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
            'content_published' => function_exists('__') ? __('Content published', 'blockshift') : 'Content published',
            'content_updated' => function_exists('__') ? __('Content updated', 'blockshift') : 'Content updated',
            'content_deleted' => function_exists('__') ? __('Content deleted', 'blockshift') : 'Content deleted',
            'menu_updated' => function_exists('__') ? __('Menus updated', 'blockshift') : 'Menus updated',
            'settings_updated' => function_exists('__') ? __('Settings updated', 'blockshift') : 'Settings updated',
            'seo_updated' => function_exists('__') ? __('SEO updated', 'blockshift') : 'SEO updated',
        ];

        $events = array_merge($coreEvents, $this->customEvents);

        if (function_exists('apply_filters')) {
            return apply_filters('blockshift/webhook_events', $events);
        }

        return $events;
    }
}
