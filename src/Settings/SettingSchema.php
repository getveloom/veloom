<?php

declare(strict_types=1);

namespace Veloom\Settings;

/**
 * Describes a single veloom setting: its type, default value, and how to
 * sanitize incoming form input.
 *
 * FW-1 FIX — SettingSchema value object.
 *
 * Previously `SettingsRepository::sanitize()` and `defaults()` each contained
 * a 150–200-line literal that had to be kept in sync manually:
 * adding a new setting required changes in three places (sanitize, defaults,
 * and SettingsPage). This class is the single source of truth for every
 * setting's type, default, and validation rule. Both methods now drive
 * from `SettingsRepository::schema()`.
 *
 * ### Type tags (used by SettingsRepository::sanitize())
 *   bool      — ! empty($input[$key]) ? 1 : 0
 *   int       — bounded integer; uses $min / $max
 *   string    — sanitize_text_field()
 *   url       — esc_url_raw()
 *   key       — sanitize_key()
 *   enum      — in_array() against $options; falls back to $default
 *   list      — delegate to named $sanitizer method on SettingsRepository
 *   raw       — pass through (for complex types handled by dedicated sanitizers)
 */
final class SettingSchema
{
    /**
     * @param string       $key       The wp_options sub-key (e.g. 'enable_posts').
     * @param string       $type      Type tag — see class docblock.
     * @param mixed        $default   Default value when unset.
     * @param int|null     $min       Minimum value for 'int' type (null = no minimum).
     * @param int|null     $max       Maximum value for 'int' type (null = no maximum).
     * @param string[]     $options   Allowed values for 'enum' type.
     * @param string|null  $sanitizer Method name on SettingsRepository for 'list' type.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly mixed $default,
        public readonly ?int $min = null,
        public readonly ?int $max = null,
        /** @var string[] */
        public readonly array $options = [],
        public readonly ?string $sanitizer = null,
    ) {
    }

    // ------------------------------------------------------------------
    // Factory helpers — keep the schema table readable
    // ------------------------------------------------------------------

    public static function bool(string $key, int $default = 0): self
    {
        return new self($key, 'bool', $default);
    }

    public static function int(string $key, int $default, ?int $min = null, ?int $max = null): self
    {
        return new self($key, 'int', $default, $min, $max);
    }

    public static function string(string $key, string $default = ''): self
    {
        return new self($key, 'string', $default);
    }

    public static function url(string $key, string $default = ''): self
    {
        return new self($key, 'url', $default);
    }

    public static function key(string $key, string $default = ''): self
    {
        return new self($key, 'key', $default);
    }

    /**
     * @param string[] $options
     */
    public static function enum(string $key, string $default, array $options): self
    {
        return new self($key, 'enum', $default, null, null, $options);
    }

    /**
     * A list whose sanitization is handled by a named private method on
     * SettingsRepository (e.g. 'sanitizeStringList', 'sanitizeOriginList').
     *
     * @param mixed $default
     */
    public static function list(string $key, mixed $default, string $sanitizer): self
    {
        return new self($key, 'list', $default, null, null, [], $sanitizer);
    }

    /**
     * A complex value whose sanitization requires special logic in a named method.
     * The sanitizer receives ($input[$key] ?? $current[$key] ?? $default) and
     * returns the sanitized value.
     *
     * @param mixed $default
     */
    public static function raw(string $key, mixed $default, string $sanitizer): self
    {
        return new self($key, 'raw', $default, null, null, [], $sanitizer);
    }
}
