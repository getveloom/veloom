<?php

declare(strict_types=1);

namespace Veloom\Support;

/**
 * PSR-3–compatible logger interface.
 *
 * Mirrors the method signatures of Psr\Log\LoggerInterface so the codebase
 * can adopt the standard contract without requiring the `psr/log` Composer
 * package. If the package is added in the future, the concrete implementations
 * below can be swapped for Psr\Log decorators at zero call-site cost.
 *
 * Log levels follow RFC 5424 (emergency → debug).
 */
interface LoggerInterface
{
    /**
     * System is unusable.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function emergency(string $message, array $context = []): void;

    /**
     * Action must be taken immediately.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function alert(string $message, array $context = []): void;

    /**
     * Critical conditions.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function critical(string $message, array $context = []): void;

    /**
     * Runtime errors that do not require immediate action but should
     * typically be logged and monitored.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void;

    /**
     * Exceptional occurrences that are not errors.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void;

    /**
     * Normal but significant events.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function notice(string $message, array $context = []): void;

    /**
     * Interesting events.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void;

    /**
     * Detailed debug information.
     *
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function debug(string $message, array $context = []): void;

    /**
     * Logs with an arbitrary level.
     *
     * @param string               $level   One of: emergency|alert|critical|error|warning|notice|info|debug
     * @param string               $message
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, array $context = []): void;
}
