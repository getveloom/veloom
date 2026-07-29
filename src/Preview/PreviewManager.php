<?php

declare(strict_types=1);

namespace Blockshift\Preview;

use Blockshift\Settings\SettingsRepository;

final class PreviewManager
{
    private const SECRET_OPTION_NAME = 'blockshift_preview_secret';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly PreviewTokenCodec $codec
    ) {
    }

    /**
     * @return array{token: string, expiresAt: string}
     */
    public function createToken(int $postId): array
    {
        $ttl = max(60, (int) $this->settings->get('preview_token_ttl', 900));
        $issuedAt = time();
        $expiresAt = $issuedAt + $ttl;

        return [
            'token' => $this->codec->create($postId, $this->ensureSecret(), $ttl, $issuedAt),
            'expiresAt' => gmdate(DATE_ATOM, $expiresAt),
        ];
    }

    public function validateToken(int $postId, string $token): bool
    {
        return $this->inspectToken($postId, $token) !== null;
    }

    /**
     * @return array<string, int>|null
     */
    public function inspectToken(int $postId, string $token): ?array
    {
        return $this->codec->decode($token, $postId, $this->ensureSecret());
    }

    public function hasSecret(): bool
    {
        $secret = get_option(self::SECRET_OPTION_NAME, '');

        return is_string($secret) && $secret !== '';
    }

    public function regenerateSecret(): void
    {
        update_option(self::SECRET_OPTION_NAME, $this->generateSecret(), false);
    }

    private function ensureSecret(): string
    {
        $secret = get_option(self::SECRET_OPTION_NAME, '');

        if (is_string($secret) && $secret !== '') {
            return $secret;
        }

        $secret = $this->generateSecret();
        update_option(self::SECRET_OPTION_NAME, $secret, false);

        return $secret;
    }

    private function generateSecret(): string
    {
        return wp_generate_password(64, true, true);
    }
}
