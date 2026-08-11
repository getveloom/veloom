<?php

declare(strict_types=1);

namespace TypeBlock\Auth;

final class TokenManager
{
    private const OPTION_NAME = 'typeblock_tokens';

    /**
     * @return array{id: string, plain_text: string}
     */
    public function createToken(string $name): array
    {
        $tokens = $this->getStoredTokens();
        $id = wp_generate_uuid4();
        $plainText = 'bs_' . wp_generate_password(40, false, false);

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

        // Tokens are prefixed with "bs_" – reject immediately without touching
        // bcrypt if the format is wrong, saving N expensive hash checks.
        if (! str_starts_with($plainText, 'bs_')) {
            return null;
        }

        $matched = null;
        $matchedId = null;

        foreach ($tokens as $id => $token) {
            if (! isset($token['hash'])) {
                continue;
            }

            if (wp_check_password($plainText, (string) $token['hash'])) {
                $matched   = $token;
                $matchedId = (string) $id;
                break; // stop after the first valid match
            }
        }

        if ($matched === null || $matchedId === null) {
            return null;
        }

        // Update last_used timestamp.
        $tokens[$matchedId]['last_used'] = current_time('mysql');
        update_option(self::OPTION_NAME, $tokens, false);

        return $tokens[$matchedId];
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
