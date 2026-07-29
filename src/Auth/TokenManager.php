<?php

declare(strict_types=1);

namespace Blockshift\Auth;

final class TokenManager
{
    private const OPTION_NAME = 'blockshift_tokens';

    /**
     * @return array{id: string, plain_text: string}
     */
    public function createToken(string $name): array
    {
        $tokens = $this->getStoredTokens();
        $id = wp_generate_uuid4();
        $plainText = 'nh_' . wp_generate_password(40, false, false);

        $tokens[$id] = [
            'id' => $id,
            'name' => $name,
            'hash' => wp_hash_password($plainText),
            'created_at' => current_time('mysql'),
            'last_used' => null,
        ];

        update_option(self::OPTION_NAME, $tokens, false);

        return [
            'id' => $id,
            'plain_text' => $plainText,
        ];
    }

    /**
     * @return array<int, array{id: string, name: string, created_at: string, last_used: string|null}>
     */
    public function listTokens(): array
    {
        $tokens = [];

        foreach ($this->getStoredTokens() as $token) {
            $tokens[] = [
                'id' => (string) $token['id'],
                'name' => (string) $token['name'],
                'created_at' => (string) $token['created_at'],
                'last_used' => is_string($token['last_used']) ? $token['last_used'] : null,
            ];
        }

        usort(
            $tokens,
            static fn (array $left, array $right): int => strcmp($right['created_at'], $left['created_at'])
        );

        return $tokens;
    }

    public function revokeToken(string $id): void
    {
        $tokens = $this->getStoredTokens();
        unset($tokens[$id]);
        update_option(self::OPTION_NAME, $tokens, false);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function validateToken(string $plainText): ?array
    {
        if ($plainText === '') {
            return null;
        }

        $tokens = $this->getStoredTokens();

        foreach ($tokens as $id => $token) {
            if (! isset($token['hash']) || ! wp_check_password($plainText, (string) $token['hash'])) {
                continue;
            }

            $tokens[$id]['last_used'] = current_time('mysql');
            update_option(self::OPTION_NAME, $tokens, false);

            return $tokens[$id];
        }

        return null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getStoredTokens(): array
    {
        $tokens = get_option(self::OPTION_NAME, []);

        return is_array($tokens) ? $tokens : [];
    }
}
