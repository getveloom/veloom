<?php

declare(strict_types=1);

namespace Blockshift\Webhooks;

/**
 * Verifies the HMAC signature on an incoming Blockshift webhook request.
 *
 * Blockshift signs outgoing webhook requests with a SHA-256 HMAC digest of
 * the raw request body, using the endpoint's configured secret. The digest
 * is sent in the `X-Blockshift-Signature` header as `sha256=<hex>`.
 *
 * During secret rotation, a second header `X-Blockshift-Signature-Previous`
 * carries the digest computed with the previous (transition) secret. This
 * allows zero-downtime rotation: a receiver that accepts either header as
 * valid will keep working throughout the rotation window.
 *
 * Usage (in a custom receiving endpoint):
 * ----------------------------------------
 * $verifier = new SignedWebhookVerifier();
 *
 * if (! $verifier->verify($rawBody, $_SERVER, $secret)) {
 *     http_response_code(401);
 *     exit;
 * }
 *
 * $payload = json_decode($rawBody, true);
 */
final class SignedWebhookVerifier
{
    public const HEADER_SIGNATURE          = 'X-Blockshift-Signature';
    public const HEADER_SIGNATURE_PREVIOUS = 'X-Blockshift-Signature-Previous';

    /**
     * Verify a raw webhook body against the configured secret.
     *
     * Accepts both the primary signature header and the transition secret
     * header so receivers keep working during secret rotation.
     *
     * @param string               $rawBody     The raw (un-decoded) request body.
     * @param array<string, mixed> $serverVars  Typically $_SERVER.
     * @param string               $secret      Primary HMAC secret.
     * @param string               $prevSecret  Transition secret (may be empty).
     */
    public function verify(
        string $rawBody,
        array $serverVars,
        string $secret,
        string $prevSecret = ''
    ): bool {
        if ($rawBody === '') {
            return false;
        }

        $primarySig = $this->extractHeader($serverVars, self::HEADER_SIGNATURE);

        if ($primarySig !== null && $this->validateSignature($rawBody, $primarySig, $secret)) {
            return true;
        }

        if ($prevSecret !== '') {
            $prevSig = $this->extractHeader($serverVars, self::HEADER_SIGNATURE_PREVIOUS);

            if ($prevSig !== null && $this->validateSignature($rawBody, $prevSig, $prevSecret)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compute the expected signature for a given body and secret.
     * Useful for testing and for building custom signing middleware.
     */
    public function sign(string $rawBody, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    }

    private function validateSignature(string $rawBody, string $givenSig, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $expected = $this->sign($rawBody, $secret);

        return hash_equals($expected, $givenSig);
    }

    /**
     * Extract a header value from a $_SERVER-like array.
     * Handles both `HTTP_X_BLOCKSHIFT_SIGNATURE` and plain header-name formats.
     *
     * @param array<string, mixed> $serverVars
     */
    private function extractHeader(array $serverVars, string $headerName): ?string
    {
        // Normalise: "X-Blockshift-Signature" → "HTTP_X_BLOCKSHIFT_SIGNATURE"
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $headerName));

        if (isset($serverVars[$serverKey])) {
            return (string) $serverVars[$serverKey];
        }

        // Also check the header name directly (useful in test contexts).
        if (isset($serverVars[$headerName])) {
            return (string) $serverVars[$headerName];
        }

        return null;
    }
}
