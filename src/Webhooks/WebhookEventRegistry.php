<?php

declare(strict_types=1);

namespace TypeBlock\Webhooks;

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
            'content_published' => function_exists('__') ? __('Content published', 'typeblock') : 'Content published',
            'content_updated' => function_exists('__') ? __('Content updated', 'typeblock') : 'Content updated',
            'content_deleted' => function_exists('__') ? __('Content deleted', 'typeblock') : 'Content deleted',
            'menu_updated' => function_exists('__') ? __('Menus updated', 'typeblock') : 'Menus updated',
            'settings_updated' => function_exists('__') ? __('Settings updated', 'typeblock') : 'Settings updated',
            'seo_updated' => function_exists('__') ? __('SEO updated', 'typeblock') : 'SEO updated',
        ];

        $events = array_merge($coreEvents, $this->customEvents);

        if (function_exists('apply_filters')) {
            return apply_filters('typeblock/webhook_events', $events);
        }

        return $events;
    }
}
