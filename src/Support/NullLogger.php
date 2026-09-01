<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * NullLogger — PSR-3–compatible no-op implementation.
 *
 * Used as the default logger when no concrete logger is configured.
 * Discards every message silently, ensuring zero overhead on production
 * environments where `WP_DEBUG` is off and no external log sink is wired.
 *
 * Register a `WpDebugLogger` (or any `LoggerInterface` implementation) in the
 * Container to replace this default:
 *
 *   $c->singleton(LoggerInterface::class, fn () => new WpDebugLogger('[veloom]'));
 */
final class NullLogger implements LoggerInterface
{
    public function emergency(string $message, array $context = []): void
    {
    }

    public function alert(string $message, array $context = []): void
    {
    }

    public function critical(string $message, array $context = []): void
    {
    }

    public function error(string $message, array $context = []): void
    {
    }

    public function warning(string $message, array $context = []): void
    {
    }

    public function notice(string $message, array $context = []): void
    {
    }

    public function info(string $message, array $context = []): void
    {
    }

    public function debug(string $message, array $context = []): void
    {
    }

    public function log(string $level, string $message, array $context = []): void
    {
    }
}
