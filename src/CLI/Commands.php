<?php

declare(strict_types=1);

namespace Blockshift\CLI;

use Blockshift\Auth\TokenManager;
use Blockshift\Cache\CacheManager;
use Blockshift\OpenAPI\Generator;
use Blockshift\SDK\TypeScriptSdkGenerator;
use Blockshift\Webhooks\WebhookDispatcher;

final class Commands
{
    public function __construct(
        private readonly CacheManager $cache,
        private readonly TokenManager $tokens,
        private readonly Generator $openApiGenerator,
        private readonly TypeScriptSdkGenerator $sdkGenerator,
        private readonly WebhookDispatcher $webhookDispatcher
    ) {
    }

    /**
     * Clear or purge the Blockshift cache.
     *
     * ## OPTIONS
     *
     * [<group>]
     * : Optional cache group or tag to flush. If omitted, flushes all caches.
     *
     * ## EXAMPLES
     *
     *     wp blockshift cache clear
     *     wp blockshift cache clear posts
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function cache(array $args, array $assocArgs): void
    {
        $action = $args[0] ?? 'clear';
        $group = $args[1] ?? null;

        if ($action === 'clear' || $action === 'purge') {
            if ($group !== null) {
                $this->cache->invalidateTags([$group]);
                $this->logSuccess("Flushed cache group/tag '{$group}'.");
            } else {
                $this->cache->flushAll();
                $this->logSuccess('Flushed all Blockshift caches.');
            }
        } else {
            $this->logError("Unknown cache command '{$action}'. Use 'clear' or 'purge'.");
        }
    }

    /**
     * Manage Blockshift API bearer tokens.
     *
     * ## OPTIONS
     *
     * <action>
     * : Action to perform: list, create, revoke.
     *
     * [--name=<name>]
     * : Name/label for token creation.
     *
     * [--id=<id>]
     * : Token ID to revoke.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function token(array $args, array $assocArgs): void
    {
        $action = $args[0] ?? 'list';

        if ($action === 'list') {
            $tokens = $this->tokens->listTokens();
            if (empty($tokens)) {
                $this->logLine('No tokens found.');
                return;
            }

            foreach ($tokens as $t) {
                $this->logLine("ID: {$t['id']} | Name: {$t['name']} | Created: {$t['created_at']}");
            }
        } elseif ($action === 'create') {
            $name = (string) ($assocArgs['name'] ?? 'CLI Generated Token');
            $created = $this->tokens->createToken($name);
            $rawToken = $created['plain_text'] ?? '';
            $this->logSuccess("Token created successfully. Raw token: {$rawToken}");
        } elseif ($action === 'revoke') {
            $id = (string) ($assocArgs['id'] ?? '');
            if ($id === '') {
                $this->logError('Please specify --id=<token_id> to revoke.');
                return;
            }

            if ($this->tokens->revokeToken($id)) {
                $this->logSuccess("Token '{$id}' revoked.");
            } else {
                $this->logError("Token '{$id}' not found.");
            }
        } else {
            $this->logError("Unknown token action '{$action}'.");
        }
    }

    /**
     * Export the OpenAPI JSON spec.
     *
     * ## OPTIONS
     *
     * [--file=<path>]
     * : File path to write the OpenAPI JSON document.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function openapi(array $args, array $assocArgs): void
    {
        $spec = $this->openApiGenerator->generate();
        $json = json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $file = $assocArgs['file'] ?? null;

        if (is_string($file) && $file !== '') {
            file_put_contents($file, $json);
            $this->logSuccess("Exported OpenAPI spec to '{$file}'.");
        } else {
            $this->logLine($json ?: '{}');
        }
    }

    /**
     * Generate the TypeScript SDK code.
     *
     * ## OPTIONS
     *
     * [--file=<path>]
     * : File path to write the TypeScript SDK string.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function sdk(array $args, array $assocArgs): void
    {
        $spec = $this->openApiGenerator->generate();
        $code = $this->sdkGenerator->generate($spec);

        $file = $assocArgs['file'] ?? null;

        if (is_string($file) && $file !== '') {
            file_put_contents($file, $code);
            $this->logSuccess("Exported TypeScript SDK to '{$file}'.");
        } else {
            $this->logLine($code);
        }
    }

    /**
     * Dispatch a test webhook.
     *
     * ## OPTIONS
     *
     * [--event=<event>]
     * : Webhook event name (e.g. content_published). Default: content_published
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function webhook(array $args, array $assocArgs): void
    {
        $event = (string) ($assocArgs['event'] ?? 'content_published');
        $this->webhookDispatcher->dispatch($event, ['test' => true, 'source' => 'wp-cli']);
        $this->logSuccess("Dispatched test webhook event '{$event}'.");
    }

    /**
     * Reindex or refresh Blockshift API routes.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function routes(array $args, array $assocArgs): void
    {
        $this->cache->invalidateTags(['routes:collection', 'openapi:collection']);
        $this->logSuccess('Reindexed Blockshift API routes.');
    }

    private function logSuccess(string $message): void
    {
        if (class_exists('WP_CLI')) {
            \WP_CLI::success($message);
        } else {
            echo "SUCCESS: {$message}\n";
        }
    }

    private function logError(string $message): void
    {
        if (class_exists('WP_CLI')) {
            \WP_CLI::error($message);
        } else {
            echo "ERROR: {$message}\n";
        }
    }

    private function logLine(string $message): void
    {
        if (class_exists('WP_CLI')) {
            \WP_CLI::line($message);
        } else {
            echo "{$message}\n";
        }
    }
}
