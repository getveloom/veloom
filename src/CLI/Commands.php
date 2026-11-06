<?php

declare(strict_types=1);

namespace Veloom\CLI;

use Veloom\AI\ContentEmbeddingManager;
use Veloom\Auth\AuditLog;
use Veloom\Auth\TokenManager;
use Veloom\Cache\CacheManager;
use Veloom\Contracts\ContentContractEngine;
use Veloom\Deployment\DeploymentManager;
use Veloom\Editorial\ContentApprovalWorkflow;
use Veloom\Editorial\ScheduledContentManager;
use Veloom\Syndication\ContentMirrorScheduler;
use Veloom\Syndication\SyndicationPusher;
use Veloom\Observability\MetricsCollector;
use Veloom\OpenAPI\Generator;
use Veloom\SDK\TypeScriptSdkGenerator;
use Veloom\Webhooks\WebhookDispatcher;

final class Commands
{
    public function __construct(
        private readonly CacheManager $cache,
        private readonly TokenManager $tokens,
        private readonly Generator $openApiGenerator,
        private readonly TypeScriptSdkGenerator $sdkGenerator,
        private readonly WebhookDispatcher $webhookDispatcher,
        private readonly ?AuditLog $auditLog,
        private readonly ?MetricsCollector $metrics,
        private readonly ?ContentEmbeddingManager $embeddingManager = null,
        private readonly ?ScheduledContentManager $scheduledManager = null,
        private readonly ?ContentApprovalWorkflow $approvalWorkflow = null,
        private readonly ?DeploymentManager $deploymentManager = null,
        private readonly ?ContentMirrorScheduler $mirrorScheduler = null,
        private readonly ?SyndicationPusher $syndicationPusher = null,
        private readonly ?ContentContractEngine $contractEngine = null,
        private readonly ?\Veloom\AI\AutoTaggingEngine $autoTagger = null,
    ) {
    }

    /**
     * Clear or purge the veloom cache.
     *
     * ## OPTIONS
     *
     * [<group>]
     * : Optional cache group or tag to flush. If omitted, flushes all caches.
     *
     * ## EXAMPLES
     *
     *     wp veloom cache clear
     *     wp veloom cache clear posts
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
                $this->logSuccess('Flushed all veloom caches.');
            }
        } else {
            $this->logError("Unknown cache command '{$action}'. Use 'clear' or 'purge'.");
        }
    }

    /**
     * Manage veloom API bearer tokens.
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
     * [--scopes=<scopes>]
     * : Comma-separated list of scopes for token creation (e.g. read:posts,read:pages).
     *
     * [--expires-in-days=<days>]
     * : Number of days until the token expires. Omit for no expiry.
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
                $expires = isset($t['expires_at']) && $t['expires_at'] !== null ? " | Expires: {$t['expires_at']}" : '';
                $scopes  = ! empty($t['scopes']) ? ' | Scopes: ' . implode(', ', $t['scopes']) : '';
                $this->logLine("ID: {$t['id']} | Name: {$t['name']} | Created: {$t['created_at']}{$expires}{$scopes}");
            }
        } elseif ($action === 'create') {
            $name          = (string) ($assocArgs['name'] ?? 'CLI Generated Token');
            $rawScopes     = (string) ($assocArgs['scopes'] ?? '');
            $scopes        = $rawScopes !== '' ? array_filter(array_map('trim', explode(',', $rawScopes))) : [];
            $expiresInDays = isset($assocArgs['expires-in-days']) ? (int) $assocArgs['expires-in-days'] : null;

            $created  = $this->tokens->createToken($name, array_values($scopes), $expiresInDays);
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
     * Export or tail the audit log from the command line.
     *
     * ## OPTIONS
     *
     * [export|tail]
     * : Action to perform. Default: export.
     *
     * [--file=<path>]
     * : File path to write the exported audit log.
     *
     * [--limit=<limit>]
     * : Number of rows to return for export/tail. Default: 50.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function audit(array $args, array $assocArgs): void
    {
        if ($this->auditLog === null) {
            $this->logError('Audit log requires veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'export';
        $limit = max(1, (int) ($assocArgs['limit'] ?? 50));
        $entries = $this->auditLog->recent($limit);

        if ($action === 'tail') {
            foreach ($entries as $entry) {
                $this->logLine(json_encode($entry, JSON_UNESCAPED_SLASHES) ?: '{}');
            }

            return;
        }

        $json = json_encode($entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $file = $assocArgs['file'] ?? null;

        if (is_string($file) && $file !== '') {
            file_put_contents($file, $json ?: '[]');
            $this->logSuccess("Exported audit log to '{$file}'.");
        } else {
            $this->logLine($json ?: '[]');
        }
    }

    /**
     * Print a live metrics snapshot from the terminal.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function metrics(array $args, array $assocArgs): void
    {
        if ($this->metrics === null) {
            $this->logError('Metrics require veloom Premium.');
            return;
        }

        $this->logLine(json_encode($this->metrics->snapshot(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
    }

    /**
     * Reindex or refresh veloom API routes.
     *
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function routes(array $args, array $assocArgs): void
    {
        $this->cache->invalidateTags(['routes:collection', 'openapi:collection']);
        $this->logSuccess('Reindexed veloom API routes.');
    }

    /**
     * Sync or backfill content embeddings for the AI search pipeline.
     *
     * ## OPTIONS
     *
     * [<action>]
     * : Action to perform: sync. Default: sync.
     *
     * [--post-type=<post-type>]
     * : Comma-separated list of post types to embed. Default: post,page
     *
     * ## EXAMPLES
     *
     *     wp veloom embeddings sync
     *     wp veloom embeddings sync --post-type=post,product
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function embeddings(array $args, array $assocArgs): void
    {
        if ($this->embeddingManager === null) {
            $this->logError('Embeddings require veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'sync';

        if ($action !== 'sync') {
            $this->logError("Unknown embeddings action '{$action}'. Use 'sync'.");
            return;
        }

        $rawTypes  = (string) ($assocArgs['post-type'] ?? 'post,page');
        $postTypes = array_filter(array_map('trim', explode(',', $rawTypes)));

        if (empty($postTypes)) {
            $this->logError('No post types specified.');
            return;
        }

        $this->logLine('Starting embedding sync for post types: ' . implode(', ', $postTypes));

        $processed = $this->embeddingManager->syncAll(
            $postTypes,
            function (int $done, int $total): void {
                if ($done % 10 === 0 || $done === $total) {
                    $this->logLine("  {$done}/{$total} posts processed…");
                }
            }
        );

        $this->logSuccess("Embedding sync complete. {$processed} posts processed.");
    }

    /**
     * Generate AI taxonomy-term suggestions for existing content.
     *
     * Suggestions are non-destructive: they are stored in post meta for the
     * editor to review, never applied automatically.
     *
     * ## OPTIONS
     *
     * [<action>]
     * : Action to perform: backfill. Default: backfill.
     *
     * [--post-type=<post-type>]
     * : Comma-separated list of post types. Default: post.
     *
     * [--dry-run]
     * : Compute suggestions without writing them to post meta.
     *
     * ## EXAMPLES
     *
     *     wp veloom autotag backfill
     *     wp veloom autotag backfill --post-type=post,page
     *     wp veloom autotag backfill --dry-run
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function autotag(array $args, array $assocArgs): void
    {
        if ($this->autoTagger === null) {
            $this->logError('Auto-tagging requires veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'backfill';

        if ($action !== 'backfill') {
            $this->logError("Unknown autotag action '{$action}'. Use 'backfill'.");
            return;
        }

        $rawTypes  = (string) ($assocArgs['post-type'] ?? 'post');
        $postTypes = array_values(array_filter(array_map('trim', explode(',', $rawTypes))));
        $dryRun    = isset($assocArgs['dry-run']);

        if ($postTypes === []) {
            $this->logError('No post types specified.');
            return;
        }

        $mode = $dryRun ? ' (dry run — nothing will be written)' : '';
        $this->logLine('Backfilling tag suggestions for: ' . implode(', ', $postTypes) . $mode);

        $result = $this->autoTagger->backfill(
            $postTypes,
            $dryRun,
            function (int $processed, int $withHits): void {
                if ($processed % 10 === 0) {
                    $this->logLine("  {$processed} processed, {$withHits} with suggestions…");
                }
            }
        );

        $verb = $dryRun ? 'would receive' : 'received';
        $this->logSuccess(
            "Auto-tag backfill complete. {$result['processed']} posts processed; "
            . "{$result['with_suggestions']} {$verb} suggestions."
        );
    }

    /**
     * List or inspect upcoming scheduled posts.
     *
     * ## OPTIONS
     *
     * [<action>]
     * : Action to perform: list. Default: list.
     *
     * [--post-type=<post-type>]
     * : Comma-separated list of post types. Default: all exposed types.
     *
     * [--limit=<limit>]
     * : Maximum posts to return. Default: 50.
     *
     * ## EXAMPLES
     *
     *     wp veloom scheduled list
     *     wp veloom scheduled list --post-type=post --limit=20
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function scheduled(array $args, array $assocArgs): void
    {
        if ($this->scheduledManager === null) {
            $this->logError('Scheduled content commands require veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'list';

        if ($action !== 'list') {
            $this->logError("Unknown scheduled action '{$action}'. Use 'list'.");
            return;
        }

        $rawTypes  = (string) ($assocArgs['post-type'] ?? '');
        $postTypes = $rawTypes !== ''
            ? array_filter(array_map('trim', explode(',', $rawTypes)))
            : [];

        $limit  = max(1, (int) ($assocArgs['limit'] ?? 50));
        $result = $this->scheduledManager->upcoming(array_values($postTypes), $limit);

        if (empty($result['items'])) {
            $this->logLine('No scheduled posts found.');
            return;
        }

        $this->logLine("Found {$result['total']} scheduled post(s):\n");

        foreach ($result['items'] as $item) {
            $countdown = gmdate('H:i:s', (int) $item['seconds_until']);
            $this->logLine(
                "[{$item['type']}] {$item['title']}"
                . " | publish_at: {$item['publish_at']}"
                . " | countdown: {$countdown}"
                . " | paths: " . implode(', ', $item['revalidate_paths'])
            );
        }
    }

    /**
     * Manage editorial approval workflow for posts.
     *
     * ## OPTIONS
     *
     * <action>
     * : Action: status, approve, reject.
     *
     * [--post-id=<id>]
     * : Post ID to act on.
     *
     * [--reason=<reason>]
     * : Rejection reason (for reject action).
     *
     * ## EXAMPLES
     *
     *     wp veloom editorial status --post-id=42
     *     wp veloom editorial approve --post-id=42
     *     wp veloom editorial reject --post-id=42 --reason="Needs more detail."
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function editorial(array $args, array $assocArgs): void
    {
        if ($this->approvalWorkflow === null) {
            $this->logError('Editorial workflow commands require veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'status';
        $postId = (int) ($assocArgs['post-id'] ?? 0);

        if ($postId <= 0) {
            $this->logError('Please specify --post-id=<id>.');
            return;
        }

        if ($action === 'status') {
            $state = $this->approvalWorkflow->getState($postId);

            if (isset($state['error'])) {
                $this->logError($state['error']);
                return;
            }

            $this->logLine(json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
            return;
        }

        if ($action === 'approve') {
            $state = $this->approvalWorkflow->approve($postId);

            if (isset($state['error'])) {
                $this->logError($state['error']);
                return;
            }

            $step    = $state['current_step'] ?? 0;
            $total   = count($state['steps'] ?? []);
            $done    = (bool) ($state['completed'] ?? false);

            if ($done) {
                $this->logSuccess("Post #{$postId} fully approved — status set to '{$state['final_status']}'.");
            } else {
                $this->logSuccess("Post #{$postId} approved at step " . ($step - 1) . " of {$total}. Next step: {$step}.");
            }

            return;
        }

        if ($action === 'reject') {
            $reason = (string) ($assocArgs['reason'] ?? '');
            $state  = $this->approvalWorkflow->reject($postId, $reason);

            if (isset($state['error'])) {
                $this->logError($state['error']);
                return;
            }

            $this->logSuccess("Post #{$postId} rejected and reset to draft.");
            return;
        }

        $this->logError("Unknown editorial action '{$action}'. Use: status, approve, reject.");
    }

    /**
     * Manage deployments to configured hosting providers.
     *
     * ## OPTIONS
     *
     * <action>
     * : Action to perform: trigger, status, targets.
     *
     * [--target=<provider>]
     * : Provider name (vercel, netlify, cloudflare-pages, generic-webhook) or "all". Default: all.
     *
     * [--deploy-id=<id>]
     * : Deploy ID for status polling (optional).
     *
     * [--force]
     * : Bypass debounce and condition checks.
     *
     * ## EXAMPLES
     *
     *     wp veloom deploy targets
     *     wp veloom deploy trigger --target=vercel
     *     wp veloom deploy trigger --target=all --force
     *     wp veloom deploy status --target=vercel
     *     wp veloom deploy status --target=vercel --deploy-id=dpl_xxx
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function deploy(array $args, array $assocArgs): void
    {
        if ($this->deploymentManager === null) {
            $this->logError('Deployment commands require veloom Premium.');
            return;
        }

        $action   = $args[0] ?? 'trigger';
        $target   = (string) ($assocArgs['target'] ?? 'all');
        $force    = isset($assocArgs['force']);
        $deployId = (string) ($assocArgs['deploy-id'] ?? '');

        if ($action === 'targets') {
            $targets = $this->deploymentManager->targets();

            if (empty($targets)) {
                $this->logLine('No deployment targets registered.');
                return;
            }

            foreach ($targets as $t) {
                $configured = $t['configured'] ? '✓ configured' : '✗ not configured';
                $this->logLine("[{$t['name']}] {$t['label']} — {$configured}");
            }

            return;
        }

        if ($action === 'trigger') {
            $this->logLine("Triggering deployment on target: {$target}…");
            $result = $this->deploymentManager->trigger($target, ['force' => $force]);

            if (! $result['triggered']) {
                $this->logLine("Deploy skipped — reason: {$result['reason']}");
                return;
            }

            foreach ($result['results'] as $providerName => $r) {
                $status = $r['triggered'] ? '✓' : '✗';
                $this->logLine("  {$status} {$providerName}: {$r['message']}");
            }

            $this->logSuccess("Deployment triggered successfully.");
            return;
        }

        if ($action === 'status') {
            $status = $this->deploymentManager->status($target, $deployId !== '' ? $deployId : null);

            if (isset($status['error'])) {
                $this->logError($status['error']);
                return;
            }

            $this->logLine("Provider:    {$target}");
            $this->logLine("State:       {$status['state']}");
            $this->logLine("URL:         " . ($status['url'] ?? '—'));
            $this->logLine("Created at:  " . ($status['created_at'] ?? '—'));
            $this->logLine("Duration:    " . ($status['duration_ms'] !== null ? $status['duration_ms'] . ' ms' : '—'));
            $this->logLine("Deploy ID:   " . ($status['deploy_id'] ?? '—'));
            return;
        }

        $this->logError("Unknown deploy action '{$action}'. Use: targets, trigger, status.");
    }

    /**
     * Manage content syndication and federation.
     *
     * ## OPTIONS
     *
     * <action>
     * : Action: sync, push, log.
     *
     * [--source=<url>]
     * : Remote veloom instance URL for sync.
     *
     * [--token=<token>]
     * : Bearer token for the remote instance.
     *
     * [--post-type=<types>]
     * : Comma-separated post types to sync. Default: post,page
     *
     * [--post-id=<id>]
     * : Post ID to push (for push action).
     *
     * [--target=<url>]
     * : Target instance URL to push to (for push action). Omit for all configured targets.
     *
     * [--limit=<n>]
     * : Maximum log entries to display (for log action). Default: 20.
     *
     * ## EXAMPLES
     *
     *     wp veloom syndication sync --source=https://cms.example.com --token=abc
     *     wp veloom syndication sync --source=https://cms.example.com --post-type=post,product
     *     wp veloom syndication push --post-id=42
     *     wp veloom syndication push --post-id=42 --target=https://partner.example.com
     *     wp veloom syndication log
     *     wp veloom syndication log --limit=50
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function syndication(array $args, array $assocArgs): void
    {
        if ($this->mirrorScheduler === null) {
            $this->logError('Syndication commands require veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'sync';

        // ---- sync ----
        if ($action === 'sync') {
            $source   = (string) ($assocArgs['source'] ?? '');
            $token    = (string) ($assocArgs['token']  ?? '');
            $rawTypes = (string) ($assocArgs['post-type'] ?? 'post,page');
            $types    = array_values(array_filter(array_map('trim', explode(',', $rawTypes))));

            if ($source !== '') {
                // Single-source sync.
                $this->logLine("Syncing from {$source}…");
                $imported = $this->mirrorScheduler->syncSource($source, $token, $types, function (int $done, int $total) {
                    if ($done % 10 === 0 || $done === $total) {
                        $this->logLine("  {$done}/" . ($total ?: '?') . " posts processed…");
                    }
                });
                $this->logSuccess("Sync complete. {$imported} posts imported/updated from {$source}.");
                return;
            }

            // All configured sources.
            $this->logLine('Running full mirror sync for all configured sources…');
            $results = $this->mirrorScheduler->runAll(function (int $done, int $total, string $src) {
                if ($done % 10 === 0 || $done === $total) {
                    $this->logLine("  [{$src}] {$done}/" . ($total ?: '?') . " processed…");
                }
            });

            if (empty($results)) {
                $this->logLine('No mirror sources configured. Add syndication_mirror_sources in veloom settings.');
                return;
            }

            foreach ($results as $url => $count) {
                $this->logLine("  {$url}: {$count} posts imported/updated.");
            }

            $total = array_sum($results);
            $this->logSuccess("Mirror sync complete. {$total} total posts imported/updated.");
            return;
        }

        // ---- push ----
        if ($action === 'push') {
            if ($this->syndicationPusher === null) {
                $this->logError('Syndication pusher is not available.');
                return;
            }

            $postId = (int) ($assocArgs['post-id'] ?? 0);
            $target = (string) ($assocArgs['target'] ?? '');

            if ($postId <= 0) {
                $this->logError('Please specify --post-id=<id>.');
                return;
            }

            $post = get_post($postId);

            if (! $post instanceof \WP_Post) {
                $this->logError("Post #{$postId} not found.");
                return;
            }

            if ($target !== '') {
                $result  = $this->syndicationPusher->pushToTarget($post, $target);
                $results = [$result];
            } else {
                $results = $this->syndicationPusher->push($post);
            }

            if (empty($results)) {
                $this->logLine('No syndication targets configured. Add syndication_targets in veloom settings.');
                return;
            }

            foreach ($results as $r) {
                $icon = $r['success'] ? '✓' : '✗';
                $this->logLine("  {$icon} {$r['target']}: {$r['message']}");
            }

            $success = ! empty(array_filter($results, fn ($r) => $r['success']));
            if ($success) {
                $this->logSuccess("Push complete for post #{$postId}.");
            } else {
                $this->logError("Push failed for post #{$postId}. Check syndication log for details.");
            }

            return;
        }

        // ---- log ----
        if ($action === 'log') {
            // Re-use SyndicationLog via the scheduler (injected as a dep).
            // We access it through mirrorScheduler's own log property would require
            // exposing it; instead read via the WordPress option directly.
            $limit   = max(1, (int) ($assocArgs['limit'] ?? 20));
            $entries = get_option('veloom_syndication_log', []);

            if (! is_array($entries) || empty($entries)) {
                $this->logLine('Syndication log is empty.');
                return;
            }

            $entries = array_slice($entries, 0, $limit);

            foreach ($entries as $e) {
                $status = $e['success'] ? '✓' : '✗';
                $this->logLine(
                    "[{$e['timestamp']}] {$status} post_id={$e['post_id']}"
                    . " target={$e['target_url']}"
                    . " code={$e['status_code']}"
                    . " {$e['message']}"
                );
            }

            return;
        }

        $this->logError("Unknown syndication action '{$action}'. Use: sync, push, log.");
    }

    /**
     * Manage content contracts — infer, validate, diff, commit, and export.
     *
     * ## OPTIONS
     *
     * <action>
     * : Action: infer, validate, diff, commit, export.
     *
     * [--post-type=<post-type>]
     * : Post type slug (required for infer, commit; optional for export).
     *
     * [--format=<format>]
     * : Output format for export: json, typescript. Default: json.
     *
     * [--from=<version>]
     * : Base version for diff (e.g. 2.0.0).
     *
     * [--file=<path>]
     * : File path to write the output.
     *
     * [--payload=<json>]
     * : JSON string payload to validate (for validate action).
     *
     * ## EXAMPLES
     *
     *     wp veloom contracts infer --post-type=post
     *     wp veloom contracts commit --post-type=post
     *     wp veloom contracts diff --from=2.0.0
     *     wp veloom contracts export --format=typescript --file=src/types/contracts.ts
     *     wp veloom contracts export --format=typescript --post-type=post,page
     *
     * @param array<int, string>   $args
     * @param array<string, mixed> $assocArgs
     */
    public function contracts(array $args, array $assocArgs): void
    {
        if ($this->contractEngine === null) {
            $this->logError('Content contracts require veloom Premium.');
            return;
        }

        $action = $args[0] ?? 'infer';

        // ---- infer ----
        if ($action === 'infer') {
            $postType = (string) ($assocArgs['post-type'] ?? 'post');
            $contract = $this->contractEngine->inferContract($postType);
            $this->logLine(json_encode($contract->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
            return;
        }

        // ---- commit ----
        if ($action === 'commit') {
            $postType  = (string) ($assocArgs['post-type'] ?? 'post');
            $committed = $this->contractEngine->commitContract($postType);
            $this->logSuccess(
                "Contract for '{$postType}' committed. Version: {$committed->version} | "
                . count($committed->fields) . " fields | Fingerprint: " . substr($committed->fingerprint(), 0, 12) . '…'
            );
            return;
        }

        // ---- diff ----
        if ($action === 'diff') {
            $from = (string) ($assocArgs['from'] ?? '');
            if ($from === '') {
                $this->logError('Please specify --from=<version> to diff.');
                return;
            }

            $diff = $this->contractEngine->diff($from);
            $this->logLine(json_encode($diff, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
            return;
        }

        // ---- export ----
        if ($action === 'export') {
            $format   = strtolower((string) ($assocArgs['format'] ?? 'json'));
            $rawTypes = (string) ($assocArgs['post-type'] ?? '');
            $types    = $rawTypes !== ''
                ? array_values(array_filter(array_map('trim', explode(',', $rawTypes))))
                : [];
            $file     = (string) ($assocArgs['file'] ?? '');

            if ($format === 'typescript') {
                $output = $this->contractEngine->exportTypeScript($types);
            } else {
                $contracts = $this->contractEngine->loadAllContracts();
                if ($types !== []) {
                    $contracts = array_intersect_key($contracts, array_flip($types));
                }
                $serialised = [];
                foreach ($contracts as $pt => $c) {
                    $serialised[$pt] = $c->toArray();
                }
                $output = json_encode($serialised, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
            }

            if ($file !== '') {
                file_put_contents($file, $output);
                $this->logSuccess("Exported contracts as {$format} to '{$file}'.");
            } else {
                $this->logLine($output);
            }

            return;
        }

        $this->logError("Unknown contracts action '{$action}'. Use: infer, commit, diff, export.");
    }

    private function logSuccess(string $message): void
    {
        if (class_exists('WP_CLI')) {
            \WP_CLI::success($message);
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output, not HTML
            echo "SUCCESS: {$message}\n";
        }
    }

    private function logError(string $message): void
    {
        if (class_exists('WP_CLI')) {
            \WP_CLI::error($message);
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output, not HTML
            echo "ERROR: {$message}\n";
        }
    }

    private function logLine(string $message): void
    {
        if (class_exists('WP_CLI')) {
            \WP_CLI::line($message);
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output, not HTML
            echo "{$message}\n";
        }
    }
}
