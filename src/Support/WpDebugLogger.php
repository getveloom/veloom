<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * WpDebugLogger — PSR-3–compatible logger backed by `error_log()`.
 *
 * Active only when `WP_DEBUG` is truthy. On production (WP_DEBUG = false)
 * every call is a no-op, making it safe to inject unconditionally.
 *
 * ### Registration example (BootstrapFree / BootstrapPremium):
 *
 *   $c->singleton(
 *       LoggerInterface::class,
 *       fn () => new WpDebugLogger('[veloom]')
 *   );
 *
 * ### Log format:
 *
 *   [prefix] LEVEL  message  {context_json}
 *
 * e.g.:
 *   [veloom] ERROR  Redis set failed: Connection refused  {"key":"posts:item:42"}
 */
final class WpDebugLogger implements LoggerInterface
{
    /** RFC 5424 severity weights — lower = more severe. */
    private const LEVELS = [
        'emergency' => 0,
        'alert'     => 1,
        'critical'  => 2,
        'error'     => 3,
        'warning'   => 4,
        'notice'    => 5,
        'info'      => 6,
        'debug'     => 7,
    ];

    /**
     * @param string $prefix     Prepended to every log line (e.g. '[veloom Redis]').
     * @param string $minLevel   Minimum severity to log. Defaults to 'debug' (log everything).
     */
    public function __construct(
        private readonly string $prefix   = '[veloom]',
        private readonly string $minLevel = 'debug',
    ) {
    }

    public function emergency(string $message, array $context = []): void
    {
        $this->log('emergency', $message, $context);
    }

    public function alert(string $message, array $context = []): void
    {
        $this->log('alert', $message, $context);
    }

    public function critical(string $message, array $context = []): void
    {
        $this->log('critical', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    public function notice(string $message, array $context = []): void
    {
        $this->log('notice', $message, $context);
    }

    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    public function debug(string $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /**
     * Core dispatch method.
     *
     * @param string               $level
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        if (! $this->isEnabled($level)) {
            return;
        }

        $line = sprintf(
            '%s %s  %s%s',
            $this->prefix,
            strtoupper($level),
            $this->interpolate($message, $context),
            $context !== [] ? '  ' . (string) json_encode($context, JSON_UNESCAPED_SLASHES) : '',
        );

        error_log($line);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function isEnabled(string $level): bool
    {
        if (! defined('WP_DEBUG') || ! WP_DEBUG) {
            return false;
        }

        $levelWeight = self::LEVELS[$level] ?? 7;
        $minWeight   = self::LEVELS[$this->minLevel] ?? 7;

        return $levelWeight <= $minWeight;
    }

    /**
     * Interpolates context values into message placeholders ({key}).
     *
     * @param array<string, mixed> $context
     */
    private function interpolate(string $message, array $context): string
    {
        if ($context === [] || ! str_contains($message, '{')) {
            return $message;
        }

        $replace = [];

        foreach ($context as $key => $value) {
            if (is_string($value) || (is_object($value) && method_exists($value, '__toString'))) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replace);
    }
}
