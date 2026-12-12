<?php

declare(strict_types=1);

namespace Veloom\Auth;

use Veloom\Settings\SettingsRepository;

/**
 * Optional JWT authentication layer for veloom.
 *
 * When enabled via Settings → veloom → Enable JWT Auth, this authenticator
 * accepts JWTs signed with HMAC-SHA256 (HS256) alongside the existing bearer
 * token system.
 *
 * SECURITY FIX #2 — JWT Secret Exposure:
 * The JWT secret is now resolved in priority order:
 *   1. PHP constant VELOOM_JWT_SECRET defined in wp-config.php  ← recommended
 *   2. Environment variable VELOOM_JWT_SECRET                   ← server env
 *   3. Database setting 'jwt_secret'                            ← legacy fallback
 *
 * Storing secrets in the database is insecure because database backups and SQL
 * injection attacks expose them. Define the constant in wp-config.php instead:
 *
 *   define('VELOOM_JWT_SECRET', 'your-256-bit-random-secret-here');
 *
 * JWT structure expected:
 *   Header:  { "alg": "HS256", "typ": "JWT" }
 *   Payload: { "sub": "<token-id>", "scopes": ["read:posts"], "iat": 1234, "exp": 1234 }
 *   Signature: HMAC-SHA256(base64url(header) + "." + base64url(payload), secret)
 *
 * This is a zero-dependency implementation using PHP's hash_hmac().
 */
final class JwtAuthenticator
{
    /** Recommended constant name for wp-config.php definition. */
    private const SECRET_CONSTANT = 'VELOOM_JWT_SECRET';

    /** Minimum secret length in bytes (32 = 256-bit equivalent). */
    private const MIN_SECRET_LENGTH = 32;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?JwtRevocationList $revocationList = null,
    ) {
    }

    /**
     * Validate a raw JWT string.
     *
     * @return array<string, mixed>|null  Decoded payload on success, null on failure.
     */
    public function validate(string $rawToken): ?array
    {
        if (! $this->settings->isEnabled('enable_jwt_auth')) {
            return null;
        }

        $secret = $this->resolveSecret();

        if ($secret === null) {
            return null;
        }

        $parts = explode('.', $rawToken);

        if (count($parts) !== 3) {
            return null;
        }

        [$headerB64, $payloadB64, $signatureB64] = $parts;

        // Verify signature.
        $expected  = $this->base64UrlEncode(hash_hmac('sha256', $headerB64 . '.' . $payloadB64, $secret, true));
        $signature = $this->normalizeBase64Url($signatureB64);

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        // Decode payload.
        $payload = json_decode($this->base64UrlDecode($payloadB64), true);

        if (! is_array($payload)) {
            return null;
        }

        // Validate expiry.
        if (isset($payload['exp']) && time() > (int) $payload['exp']) {
            return null;
        }

        // Validate not-before.
        if (isset($payload['nbf']) && time() < (int) $payload['nbf']) {
            return null;
        }

        // SEC-1 FIX: Validate the issuer claim when present.
        // JWTs issued by a different site that share the same HMAC secret
        // (e.g. a staging/production pair) must not be accepted here.
        // Legacy tokens without an `iss` claim are still accepted to avoid
        // a breaking change for existing installations.
        if (isset($payload['iss']) && function_exists('home_url')) {
            $expectedIss = (string) home_url('/');
            if ($expectedIss !== '' && rtrim((string) $payload['iss'], '/') !== rtrim($expectedIss, '/')) {
                return null;
            }
        }

        // ARCHITECTURE FIX B-3: Check JWT revocation list (jti blocklist).
        if ($this->revocationList !== null) {
            $jti = (string) ($payload['jti'] ?? '');
            if ($jti !== '' && $this->revocationList->isRevoked($jti)) {
                return null;
            }

            // Also check subject-level revocation (e.g. all tokens for a deleted user).
            $sub = (string) ($payload['sub'] ?? '');
            $iat = (int) ($payload['iat'] ?? 0);
            if ($sub !== '' && $iat > 0 && $this->revocationList->isSubjectRevoked($sub, $iat)) {
                return null;
            }
        }

        return $payload;
    }

    /**
     * Issue a signed JWT for a given token ID and scopes.
     *
     * @param array<int, string> $scopes
     */
    public function issue(string $tokenId, array $scopes = [], int $ttlSeconds = 3600): string
    {
        $secret = $this->resolveSecret();

        if ($secret === null) {
            throw new \RuntimeException(
                'JWT secret is not configured. '
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing exception, not HTML output
                . 'Define ' . self::SECRET_CONSTANT . ' in wp-config.php.'
            );
        }

        $header  = $this->base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $now     = time();

        $payload = $this->base64UrlEncode((string) json_encode([
            'sub'    => $tokenId,
            'scopes' => $scopes,
            'iat'    => $now,
            'exp'    => $now + $ttlSeconds,
            'iss'    => function_exists('home_url') ? (string) home_url('/') : '',
            'jti'    => bin2hex(random_bytes(16)), // Unique JWT ID for revocation support
        ]));

        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', $header . '.' . $payload, $secret, true)
        );

        return $header . '.' . $payload . '.' . $signature;
    }

    // ------------------------------------------------------------------
    // Secret resolution
    // ------------------------------------------------------------------

    /**
     * Resolve the JWT signing secret in priority order.
     *
     * SECURITY FIX #2: Prefer wp-config constant over database value to
     * prevent secret exposure via database backup or SQL injection.
     *
     * @return string|null  Secret string, or null if not configured / too short.
     */
    public function resolveSecret(): ?string
    {
        // Priority 1: PHP constant defined in wp-config.php (most secure).
        if (defined(self::SECRET_CONSTANT)) {
            $secret = (string) \constant(self::SECRET_CONSTANT);
            if ($this->isSecretStrong($secret)) {
                return $secret;
            }
        }

        // Priority 2: Environment variable (server-level secret injection).
        $envSecret = (string) getenv(self::SECRET_CONSTANT);
        if ($envSecret !== '' && $this->isSecretStrong($envSecret)) {
            return $envSecret;
        }

        // Priority 3: Database fallback — DISABLED for security.
        //
        // Accepting the JWT secret from wp_options is insecure because any SQL
        // dump, database backup, or SQL injection in another plugin would expose
        // the signing key. Rather than silently degrade to an insecure state,
        // JWT auth is disabled when neither a constant nor an env var is set.
        //
        // Migration path for existing installs using the DB setting:
        //   1. Copy the jwt_secret value from Settings → veloom → Authentication.
        //   2. Add to wp-config.php:  define('VELOOM_JWT_SECRET', '<your-secret>');
        //   3. JWT auth will automatically re-enable on the next request.
        $dbSecret = (string) $this->settings->get('jwt_secret', '');
        if ($dbSecret !== '') {
            error_log(
                '[veloom][SECURITY] JWT auth is disabled: the jwt_secret is stored only in '
                . 'the database, which is insecure. Define ' . self::SECRET_CONSTANT
                . ' in wp-config.php to re-enable JWT auth: '
                . "define('" . self::SECRET_CONSTANT . "', '<your-secret>');"
            );
        }

        return null;
    }

    /**
     * Returns true if the secret meets minimum security requirements.
     *
     * A JWT secret shorter than MIN_SECRET_LENGTH characters is trivially
     * brute-forceable offline against captured tokens.
     */
    private function isSecretStrong(string $secret): bool
    {
        return strlen($secret) >= self::MIN_SECRET_LENGTH;
    }

    // ------------------------------------------------------------------
    // Base64URL helpers
    // ------------------------------------------------------------------

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
    }

    private function normalizeBase64Url(string $data): string
    {
        return rtrim(strtr($data, '+/', '-_'), '=');
    }
}
