<?php

declare(strict_types=1);

namespace TypeBlock\Auth;

use TypeBlock\Settings\SettingsRepository;

/**
 * Optional JWT authentication layer for TypeBlock.
 *
 * When enabled via Settings → TypeBlock → Enable JWT Auth, this authenticator
 * accepts JWTs signed with HMAC-SHA256 (HS256) alongside the existing bearer
 * token system. The JWT secret is stored in the typeblock settings.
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
    public function __construct(
        private readonly SettingsRepository $settings,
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

        $secret = (string) $this->settings->get('jwt_secret', '');

        if ($secret === '') {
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

        return $payload;
    }

    /**
     * Issue a signed JWT for a given token ID and scopes.
     *
     * @param array<int, string> $scopes
     */
    public function issue(string $tokenId, array $scopes = [], int $ttlSeconds = 3600): string
    {
        $secret = (string) $this->settings->get('jwt_secret', '');

        if ($secret === '') {
            throw new \RuntimeException('JWT secret is not configured.');
        }

        $header  = $this->base64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $now     = time();

        $payload = $this->base64UrlEncode((string) json_encode([
            'sub'    => $tokenId,
            'scopes' => $scopes,
            'iat'    => $now,
            'exp'    => $now + $ttlSeconds,
            'iss'    => function_exists('home_url') ? (string) home_url('/') : '',
        ]));

        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', $header . '.' . $payload, $secret, true)
        );

        return $header . '.' . $payload . '.' . $signature;
    }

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
