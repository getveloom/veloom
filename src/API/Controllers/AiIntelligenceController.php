<?php

declare(strict_types=1);

namespace Veloom\API\Controllers;

use Veloom\AI\ContentFreshnessMonitor;
use Veloom\AI\ContentIntelligenceEngine;
use Veloom\Cache\CacheManager;
use Veloom\Settings\SettingsRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * AI Content Intelligence Controller — Phase 30.
 *
 * Endpoints (all local computation, no external API):
 *   POST /ai/suggest             — Draft suggestions: related posts, terms,
 *                                  reading time, readability, keyword gaps.
 *   GET  /ai/content-graph       — Site-wide weighted content similarity graph.
 *   POST /ai/rewrite-for-channel — Channel-optimised representation of a post.
 *   GET  /ai/stale-content       — Content flagged for review by freshness score.
 */
final class AiIntelligenceController extends BaseController
{
    public function __construct(
        SettingsRepository $settings,
        CacheManager $cache,
        private readonly ContentIntelligenceEngine $engine,
        private readonly ContentFreshnessMonitor $freshness,
    ) {
        parent::__construct($settings, $cache);
    }

    public function register_routes(): void
    {
        $base = $this->namespace;

        register_rest_route($base, '/ai/suggest', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'suggest'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'title' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                    'description'       => 'Draft title.',
                ],
                'paragraph' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_textarea_field',
                    'description'       => 'Opening paragraph or body text of the draft.',
                ],
                'limit' => [
                    'type'              => 'integer',
                    'default'           => 5,
                    'minimum'           => 1,
                    'maximum'           => 20,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Max related posts / suggested terms.',
                ],
            ],
        ]]);

        register_rest_route($base, '/ai/content-graph', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'contentGraph'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'max_nodes' => [
                    'type'              => 'integer',
                    'default'           => 200,
                    'minimum'           => 1,
                    'maximum'           => 1000,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Maximum posts to include as graph nodes.',
                ],
            ],
        ]]);

        register_rest_route($base, '/ai/rewrite-for-channel', [[
            'methods'             => 'POST',
            'callback'            => [$this, 'rewriteForChannel'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'id' => [
                    'type'              => 'integer',
                    'required'          => true,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Post ID to rewrite.',
                ],
                'channel' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_key',
                    'description'       => 'Target channel: voice, email, signage, mobile, summary.',
                ],
            ],
        ]]);

        register_rest_route($base, '/ai/stale-content', [[
            'methods'             => 'GET',
            'callback'            => [$this, 'staleContent'],
            'permission_callback' => $this->authenticator?->maybeRequire('read:posts') ?? '__return_true',
            'args'                => [
                'threshold' => [
                    'type'        => 'number',
                    'default'     => 0.4,
                    'minimum'     => 0,
                    'maximum'     => 1,
                    'description' => 'Freshness score below which content is flagged stale (0–1).',
                ],
                'max_scan' => [
                    'type'              => 'integer',
                    'default'           => 200,
                    'minimum'           => 1,
                    'maximum'           => 1000,
                    'sanitize_callback' => 'absint',
                    'description'       => 'Maximum posts to scan.',
                ],
            ],
        ]]);
    }

    // ------------------------------------------------------------------
    // Handlers
    // ------------------------------------------------------------------

    public function suggest(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $title     = (string) $request->get_param('title');
        $paragraph = (string) $request->get_param('paragraph');
        $limit     = (int) $request->get_param('limit');

        if (trim($title . $paragraph) === '') {
            return $this->error(
                'veloom_ai_empty_draft',
                'Provide at least a title or a paragraph to analyse.',
                400
            );
        }

        return $this->respond($this->engine->suggestForDraft($title, $paragraph, $limit));
    }

    public function contentGraph(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $maxNodes = (int) $request->get_param('max_nodes');

        $cacheParts = ['content-graph', $maxNodes];
        $cached     = $this->cache->get('veloom_ai', $cacheParts);
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $graph = $this->engine->contentGraph($maxNodes);

        $this->cache->set('veloom_ai', $cacheParts, $graph, $this->ttl(), ['ai:collection']);

        return $this->respond($graph);
    }

    public function rewriteForChannel(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $postId  = (int) $request->get_param('id');
        $channel = (string) $request->get_param('channel');

        $result = $this->engine->rewriteForChannel($postId, $channel);

        if ($result === null) {
            return $this->error('veloom_ai_not_found', 'Post not found.', 404);
        }

        return $this->respond($result);
    }

    public function staleContent(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $threshold = (float) $request->get_param('threshold');
        $maxScan   = (int) $request->get_param('max_scan');

        $cacheParts = ['stale-content', $threshold, $maxScan];
        $cached     = $this->cache->get('veloom_ai', $cacheParts);
        if (is_array($cached)) {
            return $this->respond($cached);
        }

        $result = $this->freshness->staleContent($threshold, $maxScan);

        $this->cache->set('veloom_ai', $cacheParts, $result, $this->ttl(), ['ai:collection']);

        return $this->respond($result);
    }
}
