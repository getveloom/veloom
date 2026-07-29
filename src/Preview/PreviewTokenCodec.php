<?php

declare(strict_types=1);

namespace Blockshift\Preview;

final class PreviewTokenCodec
{
    public function create(int $postId, string $secret, int $ttl, ?int $issuedAt = null): string
    {
        $issuedAt ??= time();

        $payload = [
            'post_id' => $postId,
            'iat' => $issuedAt,
            'exp' => $issuedAt + max(60, $ttl),
        ];

        $encodedPayload = $this->encode($payload);
        $signature = hash_hmac('sha256', $encodedPayload, $secret);

        return $encodedPayload . '.' . $signature;
    }

    /**
     * @return array<string, int>|null
     */
    public function decode(string $token, int $postId, string $secret, ?int $now = null): ?array
    {
        $now ??= time();

        if (! str_contains($token, '.')) {
            return null;
        }

        [$encodedPayload, $signature] = explode('.', $token, 2);
        $expectedSignature = hash_hmac('sha256', $encodedPayload, $secret);

        if (! hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $payload = json_decode($this->decodeString($encodedPayload), true);

        if (! is_array($payload)) {
            return null;
        }

        $tokenPostId = (int) ($payload['post_id'] ?? 0);
        $expiresAt = (int) ($payload['exp'] ?? 0);
        $issuedAt = (int) ($payload['iat'] ?? 0);

        if ($tokenPostId !== $postId || $issuedAt <= 0 || $expiresAt <= $now) {
            return null;
        }

        return [
            'post_id' => $tokenPostId,
            'iat' => $issuedAt,
            'exp' => $expiresAt,
        ];
    }

    /**
     * @param array<string, int> $payload
     */
    private function encode(array $payload): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
    }

    private function decodeString(string $value): string
    {
        $padded = str_pad($value, (int) ceil(strlen($value) / 4) * 4, '=', STR_PAD_RIGHT);
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        return is_string($decoded) ? $decoded : '';
    }
}
