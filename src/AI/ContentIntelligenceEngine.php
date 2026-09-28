<?php

declare(strict_types=1);

namespace Veloom\AI;

use Veloom\AI\Providers\SemanticSearchProviderInterface;
use Veloom\Settings\SettingsRepository;
use WP_Post;

/**
 * ContentIntelligenceEngine — Phase 30.
 *
 * Turns veloom into an active content assistant using ONLY local computation
 * on top of the existing veloom AI primitives (ContentEmbeddingManager plaintext
 * extraction + the SemanticSearchProvider's search/related). No external API is
 * ever called; everything here is deterministic WordPress-side analysis.
 *
 * Provides:
 *   - suggestForDraft()  — related posts to link, suggested taxonomy terms,
 *                          reading time, readability score, SEO keyword gaps,
 *                          from a partial draft (title + opening paragraph).
 *   - contentGraph()     — a weighted similarity graph across the site: clusters,
 *                          underserved topics, and orphaned/stale content.
 *   - rewriteForChannel() — a channel-optimised representation of a post
 *                          (voice, email, signage, …). Editorial review required.
 */
final class ContentIntelligenceEngine
{
    /**
     * Common English stop words excluded from keyword analysis. Kept small and
     * local — this is heuristic keyword extraction, not NLP.
     *
     * @var string[]
     */
    private const STOP_WORDS = [
        'the', 'a', 'an', 'and', 'or', 'but', 'if', 'then', 'else', 'when',
        'at', 'by', 'for', 'with', 'about', 'against', 'between', 'into',
        'through', 'during', 'before', 'after', 'above', 'below', 'to', 'from',
        'up', 'down', 'in', 'out', 'on', 'off', 'over', 'under', 'again',
        'further', 'once', 'here', 'there', 'all', 'any', 'both', 'each',
        'few', 'more', 'most', 'other', 'some', 'such', 'no', 'nor', 'not',
        'only', 'own', 'same', 'so', 'than', 'too', 'very', 'can', 'will',
        'just', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'have',
        'has', 'had', 'do', 'does', 'did', 'of', 'this', 'that', 'these',
        'those', 'it', 'its', 'as', 'we', 'you', 'they', 'he', 'she', 'i',
        'them', 'their', 'our', 'your', 'his', 'her',
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SemanticSearchProviderInterface $provider,
        private readonly ContentEmbeddingManager $embeddings,
    ) {
    }

    // ------------------------------------------------------------------
    // Draft suggestions
    // ------------------------------------------------------------------

    /**
     * Analyse a partial draft and return actionable suggestions.
     *
     * @param  string $title      Draft title.
     * @param  string $paragraph  Opening paragraph (or any body text).
     * @param  int    $limit      Max related posts / suggested terms.
     * @return array{
     *     related_posts: array<int, array{id:int,slug:string,title:string,type:string,score:float}>,
     *     suggested_terms: array<int, array{taxonomy:string,name:string,slug:string,term_id:int,score:float}>,
     *     reading_time_minutes: float,
     *     word_count: int,
     *     readability: array{score:float,grade:string},
     *     keyword_gaps: array<int, string>
     * }
     */
    public function suggestForDraft(string $title, string $paragraph, int $limit = 5): array
    {
        $limit = max(1, min(20, $limit));
        $text  = trim($title . "\n\n" . $paragraph);
        $query = trim($title !== '' ? $title : $paragraph);

        $related = $query !== ''
            ? $this->provider->search($query, ['limit' => $limit])
            : [];

        // Never suggest linking a post to itself is impossible here (no post id
        // yet — this is a draft), so related is returned as-is.
        $relatedPosts = array_map(
            static fn (array $r): array => [
                'id'    => (int) $r['id'],
                'slug'  => (string) $r['slug'],
                'title' => (string) $r['title'],
                'type'  => (string) $r['type'],
                'score' => (float) $r['score'],
            ],
            $related
        );

        return [
            'related_posts'        => $relatedPosts,
            'suggested_terms'      => $this->termsFromRelated($relatedPosts, $limit),
            'word_count'           => $this->wordCount($text),
            'reading_time_minutes' => $this->readingTimeMinutes($text),
            'readability'          => $this->readability($paragraph !== '' ? $paragraph : $text),
            'keyword_gaps'         => $this->keywordGaps($text, $relatedPosts),
        ];
    }

    // ------------------------------------------------------------------
    // Site content graph
    // ------------------------------------------------------------------

    /**
     * Build a weighted content similarity graph across published content.
     *
     * Similarity is taxonomy-overlap based (delegated to the search provider's
     * related()), so it works with zero infrastructure. Nodes carry their
     * degree; edges carry the pairwise similarity score.
     *
     * @param  int $maxNodes  Cap on posts analysed (perf guard).
     * @return array{
     *     nodes: array<int, array{id:int,title:string,type:string,degree:int,orphan:bool}>,
     *     edges: array<int, array{source:int,target:int,weight:float}>,
     *     clusters: array<int, array<int, int>>,
     *     orphans: array<int, int>,
     *     underserved_terms: array<int, array{taxonomy:string,name:string,count:int}>
     * }
     */
    public function contentGraph(int $maxNodes = 200): array
    {
        $maxNodes = max(1, min(1000, $maxNodes));
        $postIds  = $this->publishedIds($maxNodes);

        $nodes    = [];
        $edges    = [];
        $seenEdge = [];
        $degree   = [];

        // Pre-warm the WordPress post cache so each get_post() call inside the
        // loop is a cache hit rather than an individual DB query (N+1 fix).
        // _prime_post_caches() was introduced in WP 6.1; the function_exists
        // guard keeps the code safe on older installs that somehow bypass the
        // "Requires at least: 6.8" header check.
        if (function_exists('_prime_post_caches')) {
            _prime_post_caches($postIds, false, false);
        }

        foreach ($postIds as $postId) {
            $post = get_post($postId);
            if (! $post instanceof WP_Post) {
                continue;
            }

            $nodes[$postId] = [
                'id'     => $postId,
                'title'  => (string) $post->post_title,
                'type'   => (string) $post->post_type,
                'degree' => 0,
                'orphan' => false,
            ];

            $related = $this->provider->related($postId, ['limit' => 8]);
            foreach ($related as $rel) {
                $target = (int) $rel['id'];
                $weight = (float) ($rel['score'] ?? 0.0);

                if ($target === $postId || ! in_array($target, $postIds, true) || $weight <= 0.0) {
                    continue;
                }

                // Deduplicate undirected edges.
                $key = $postId < $target ? "{$postId}:{$target}" : "{$target}:{$postId}";
                if (isset($seenEdge[$key])) {
                    continue;
                }
                $seenEdge[$key] = true;

                $edges[]          = ['source' => $postId, 'target' => $target, 'weight' => round($weight, 4)];
                $degree[$postId]  = ($degree[$postId] ?? 0) + 1;
                $degree[$target]  = ($degree[$target] ?? 0) + 1;
            }
        }

        // Apply degrees + orphan flags.
        $orphans = [];
        foreach ($nodes as $id => &$node) {
            $node['degree'] = $degree[$id] ?? 0;
            if ($node['degree'] === 0) {
                $node['orphan'] = true;
                $orphans[]      = $id;
            }
        }
        unset($node);

        return [
            'nodes'             => array_values($nodes),
            'edges'             => $edges,
            'clusters'          => $this->clusters($edges),
            'orphans'           => $orphans,
            'underserved_terms' => $this->underservedTerms(),
        ];
    }

    // ------------------------------------------------------------------
    // Channel rewrite
    // ------------------------------------------------------------------

    /**
     * Produce a channel-optimised representation of a post. This is a
     * deterministic local transform of the post's plaintext — NOT AI-generated
     * copy — so it never leaves the server and always requires editorial review
     * before publishing.
     *
     * @param  int    $postId
     * @param  string $channel  Target channel: 'voice' | 'email' | 'signage' |
     *                          'mobile' | 'summary'. Unknown channels fall back
     *                          to a trimmed plaintext.
     * @return array{
     *     id:int, channel:string, title:string, content:string,
     *     word_count:int, review_required:bool, notes:string
     * }|null  Null when the post does not exist.
     */
    public function rewriteForChannel(int $postId, string $channel): ?array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return null;
        }

        $channel   = strtolower(trim($channel)) ?: 'summary';
        $plaintext = $this->embeddings->buildPlaintext($post);

        $content = match ($channel) {
            'voice'   => $this->shapeForVoice($plaintext),
            'email'   => $this->shapeForEmail((string) $post->post_title, $plaintext),
            'signage' => $this->shapeForSignage((string) $post->post_title, $plaintext),
            'mobile'  => $this->truncateWords($plaintext, 120),
            default   => $this->truncateWords($plaintext, 60),
        };

        /**
         * Allow per-channel content mutation before delivery. Mirrors the
         * Omnichannel channel_transform_{channel} convention.
         *
         * @param string  $content Channel-shaped content.
         * @param WP_Post $post    Source post.
         */
        $content = (string) apply_filters("veloom/ai_rewrite_{$channel}", $content, $post);

        return [
            'id'              => $postId,
            'channel'         => $channel,
            'title'           => (string) $post->post_title,
            'content'         => $content,
            'word_count'      => $this->wordCount($content),
            'review_required' => true,
            'notes'           => 'Locally generated channel adaptation. Editorial review required before publish.',
        ];
    }

    // ------------------------------------------------------------------
    // Text metrics (local, deterministic)
    // ------------------------------------------------------------------

    public function wordCount(string $text): int
    {
        $text = trim(wp_strip_all_tags($text));
        if ($text === '') {
            return 0;
        }

        return count(preg_split('/\s+/', $text) ?: []);
    }

    /**
     * Reading time in minutes at 200 wpm, rounded to one decimal.
     */
    public function readingTimeMinutes(string $text): float
    {
        $words = $this->wordCount($text);

        return round($words / 200, 1);
    }

    /**
     * Flesch Reading Ease score + a coarse grade band. Fully local: uses a
     * syllable heuristic (vowel-group counting).
     *
     * @return array{score:float,grade:string}
     */
    public function readability(string $text): array
    {
        $plain = trim(wp_strip_all_tags($text));
        if ($plain === '') {
            return ['score' => 0.0, 'grade' => 'n/a'];
        }

        $sentences = max(1, preg_match_all('/[.!?]+(\s|$)/', $plain));
        $words     = preg_split('/\s+/', $plain) ?: [];
        $wordCount = max(1, count($words));

        $syllables = 0;
        foreach ($words as $word) {
            $syllables += $this->countSyllables($word);
        }

        // Flesch Reading Ease.
        $score = 206.835
            - 1.015 * ($wordCount / $sentences)
            - 84.6 * ($syllables / $wordCount);
        $score = round(max(0.0, min(100.0, $score)), 1);

        return ['score' => $score, 'grade' => $this->fleschGrade($score)];
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Suggested taxonomy terms derived from the most related posts' terms,
     * scored by frequency across the related set (0–1).
     *
     * @param  array<int, array{id:int}> $relatedPosts
     * @return array<int, array{taxonomy:string,name:string,slug:string,term_id:int,score:float}>
     */
    private function termsFromRelated(array $relatedPosts, int $limit): array
    {
        if ($relatedPosts === []) {
            return [];
        }

        $counts = [];
        $meta   = [];
        $total  = count($relatedPosts);

        foreach ($relatedPosts as $rp) {
            $postId     = (int) $rp['id'];
            $taxonomies = get_object_taxonomies(get_post_type($postId) ?: 'post');

            foreach ($taxonomies as $taxonomy) {
                $terms = get_the_terms($postId, $taxonomy);
                if (! is_array($terms)) {
                    continue;
                }
                foreach ($terms as $term) {
                    $key          = $taxonomy . ':' . (int) $term->term_id;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                    $meta[$key]   = [
                        'taxonomy' => $taxonomy,
                        'name'     => (string) $term->name,
                        'slug'     => (string) $term->slug,
                        'term_id'  => (int) $term->term_id,
                    ];
                }
            }
        }

        arsort($counts);

        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $key => $count) {
            $out[] = $meta[$key] + ['score' => round($count / $total, 4)];
        }

        return $out;
    }

    /**
     * Keyword gaps: frequent keywords in the draft that do NOT appear in any
     * related post title — candidate topics that are underserved on the site.
     *
     * @param  array<int, array{title:string}> $relatedPosts
     * @return array<int, string>
     */
    private function keywordGaps(string $text, array $relatedPosts): array
    {
        $keywords = $this->topKeywords($text, 10);
        if ($keywords === []) {
            return [];
        }

        $relatedText = strtolower(implode(' ', array_map(
            static fn (array $r): string => (string) $r['title'],
            $relatedPosts
        )));

        $gaps = [];
        foreach ($keywords as $word) {
            if (! str_contains($relatedText, $word)) {
                $gaps[] = $word;
            }
        }

        return array_values(array_slice($gaps, 0, 8));
    }

    /**
     * Top keywords by frequency, excluding stop words and short tokens.
     *
     * @return array<int, string>
     */
    private function topKeywords(string $text, int $limit): array
    {
        $plain = strtolower(wp_strip_all_tags($text));
        $words = preg_split('/[^a-z0-9]+/', $plain) ?: [];

        $counts = [];
        foreach ($words as $word) {
            if (strlen($word) < 4 || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }
            $counts[$word] = ($counts[$word] ?? 0) + 1;
        }

        arsort($counts);

        return array_keys(array_slice($counts, 0, $limit, true));
    }

    /**
     * Group edges into connected components (simple union-find) → clusters.
     *
     * @param  array<int, array{source:int,target:int,weight:float}> $edges
     * @return array<int, array<int, int>>
     */
    private function clusters(array $edges): array
    {
        $parent = [];
        $find = static function (int $x) use (&$parent, &$find): int {
            while (isset($parent[$x]) && $parent[$x] !== $x) {
                $x = $parent[$x];
            }
            return $x;
        };

        foreach ($edges as $edge) {
            $a = $edge['source'];
            $b = $edge['target'];
            $parent[$a] ??= $a;
            $parent[$b] ??= $b;
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$ra] = $rb;
            }
        }

        $groups = [];
        foreach (array_keys($parent) as $node) {
            $root            = $find($node);
            $groups[$root][] = $node;
        }

        // Only return clusters with 2+ members.
        return array_values(array_filter($groups, static fn (array $g): bool => count($g) > 1));
    }

    /**
     * Taxonomy terms with the fewest assigned posts — "underserved" topics.
     *
     * @return array<int, array{taxonomy:string,name:string,count:int}>
     */
    private function underservedTerms(): array
    {
        $taxonomies = get_object_taxonomies('post');
        $terms      = [];

        foreach ($taxonomies as $taxonomy) {
            $found = get_terms([
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'number'     => 100,
            ]);

            if (! is_array($found)) {
                continue;
            }

            foreach ($found as $term) {
                $terms[] = [
                    'taxonomy' => $taxonomy,
                    'name'     => (string) $term->name,
                    'count'    => (int) $term->count,
                ];
            }
        }

        usort($terms, static fn (array $a, array $b): int => $a['count'] <=> $b['count']);

        return array_slice($terms, 0, 10);
    }

    private function shapeForVoice(string $plaintext): string
    {
        // Voice: short sentences, no brackets/markup artefacts, first ~150 words.
        $text = preg_replace('/\[[^\]]*\]/', '', $plaintext) ?? $plaintext;
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return $this->truncateWords(trim($text), 150);
    }

    private function shapeForEmail(string $title, string $plaintext): string
    {
        $body = $this->truncateWords($plaintext, 180);

        return trim($title) . "\n\n" . $body;
    }

    private function shapeForSignage(string $title, string $plaintext): string
    {
        // Signage: headline + one short line.
        return strtoupper(trim($title)) . "\n" . $this->truncateWords($plaintext, 20);
    }

    private function truncateWords(string $text, int $limit): string
    {
        $text = trim(wp_strip_all_tags($text));
        if ($text === '') {
            return '';
        }

        $words = preg_split('/\s+/', $text) ?: [];
        if (count($words) <= $limit) {
            return $text;
        }

        return implode(' ', array_slice($words, 0, $limit)) . '…';
    }

    /**
     * Coarse syllable count via vowel-group heuristic.
     */
    private function countSyllables(string $word): int
    {
        $word = strtolower(preg_replace('/[^a-z]/', '', $word) ?? '');
        if ($word === '') {
            return 0;
        }

        $groups = preg_match_all('/[aeiouy]+/', $word);
        // Silent trailing 'e' adjustment.
        if (str_ends_with($word, 'e') && $groups > 1) {
            $groups--;
        }

        return max(1, (int) $groups);
    }

    private function fleschGrade(float $score): string
    {
        return match (true) {
            $score >= 90.0 => 'very easy',
            $score >= 70.0 => 'easy',
            $score >= 60.0 => 'standard',
            $score >= 50.0 => 'fairly difficult',
            $score >= 30.0 => 'difficult',
            default        => 'very difficult',
        };
    }

    /**
     * @return int[]
     */
    private function publishedIds(int $limit): array
    {
        $ids = get_posts([
            'post_type'              => $this->exposedPostTypes(),
            'post_status'            => 'publish',
            'posts_per_page'         => $limit,
            'fields'                 => 'ids',
            'orderby'                => 'ID',
            'order'                  => 'ASC',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);

        return array_map('intval', is_array($ids) ? $ids : []);
    }

    /**
     * @return string[]
     */
    private function exposedPostTypes(): array
    {
        $types = $this->settings->get('exposed_post_types', ['post', 'page']);

        return is_array($types) ? array_values($types) : ['post', 'page'];
    }
}
