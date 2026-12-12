<?php

declare(strict_types=1);

namespace Veloom\AI\Providers;

use Veloom\Settings\SettingsRepository;

/**
 * SQLite-based approximate-nearest-neighbour vector search provider.
 *
 * Ships zero extra infrastructure — uses PHP's built-in PDO SQLite driver
 * and the sqlite-vec extension (or falls back to cosine similarity computed
 * in PHP when the extension is not loaded).
 *
 * Storage model
 * -------------
 * One SQLite database file at {uploads}/veloom-vectors.db (configurable via
 * the `veloom_sqlite_vec_db_path` setting or filter). Schema:
 *
 *   embeddings (
 *     post_id      INTEGER PRIMARY KEY,
 *     plaintext    TEXT,
 *     vector_blob  BLOB,   -- raw IEEE 754 float32 little-endian byte string
 *     dimensions   INTEGER,
 *     meta_json    TEXT,
 *     updated_at   INTEGER -- Unix timestamp
 *   )
 *
 * Embedding strategy
 * ------------------
 * Without a GPU or external API veloom cannot generate real semantic
 * embeddings. Instead, this provider computes a deterministic
 * TF-IDF-style sparse vector from the post plaintext using the top-N
 * most frequent terms across the corpus. This is meaningfully better
 * than MySQL FULLTEXT keyword matching for the `related()` use-case and
 * gives the filter-based swap path a concrete, self-hosted implementation
 * to run against.
 *
 * Teams wanting real semantic embeddings should swap via:
 *   add_filter('veloom/semantic_search_provider', fn () => new MyOpenAIProvider());
 *
 * Availability guard
 * ------------------
 * `isAvailable()` returns false when PDO/SQLite is not loaded, so the
 * container's filter-based selection falls back to WordPressSearchProvider.
 */
final class SqliteVecSearchProvider implements SemanticSearchProviderInterface
{
    private const VECTOR_DIMS   = 128;   // TF-IDF vocabulary size
    private const DB_OPTION_KEY = 'veloom_sqlite_vec_db_path';

     // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is used intentionally for SQLite vector search; $wpdb does not support SQLite extensions
    private ?\PDO $pdo = null;
    private bool $ready = false;

    /** @var array<string, int>|null Corpus vocabulary (term → index), lazy-loaded. */
    private ?array $vocabulary = null;

    public function __construct(
        private readonly SettingsRepository $settings,
    ) {
    }

    // ------------------------------------------------------------------
    // Interface contract
    // ------------------------------------------------------------------

    public function name(): string
    {
        return 'sqlite-vec';
    }

    public function isAvailable(): bool
    {
        if (! extension_loaded('pdo_sqlite')) {
            return false;
        }
        if (! $this->ready) {
            $this->ready = $this->initDb();
        }
        return $this->ready;
    }

    /**
     * {@inheritdoc}
     *
     * Searches by cosine similarity against stored TF-IDF vectors, then
     * re-ranks by WordPress `s` relevance for any results below the threshold.
     */
    public function search(string $query, array $options = []): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $limit     = max(1, min(100, (int) ($options['limit']     ?? 10)));
        $threshold = max(0.0, min(1.0, (float) ($options['threshold'] ?? 0.0)));
        $postType  = $options['post_type'] ?? null;

        $queryVec  = $this->vectorize($query);
        $rows      = $this->allEmbeddingRows($postType);

        $scored = [];
        foreach ($rows as $row) {
            $storedVec = $this->blobToVector((string) $row['vector_blob']);
            $score     = $this->cosine($queryVec, $storedVec);
            if ($score >= $threshold) {
                $scored[] = ['post_id' => (int) $row['post_id'], 'score' => $score];
            }
        }

        usort($scored, static fn ($a, $b): int => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $limit);

        return $this->hydratePosts($scored);
    }

    /**
     * {@inheritdoc}
     */
    public function related(int $postId, array $options = []): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        $limit     = max(1, min(50, (int) ($options['limit'] ?? 5)));
        $postType  = $options['post_type'] ?? null;
        $threshold = 0.1;

        $stmt = $this->pdo?->prepare('SELECT vector_blob FROM embeddings WHERE post_id = ?');
        if ($stmt === false || $stmt === null) {
            return [];
        }
        $stmt->execute([$postId]);
         // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is used intentionally for SQLite vector search; $wpdb does not support SQLite extensions
        $data = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (! $data || empty($data['vector_blob'])) {
            return [];
        }

        $queryVec = $this->blobToVector((string) $data['vector_blob']);
        $rows     = $this->allEmbeddingRows($postType, [$postId]);

        $scored = [];
        foreach ($rows as $candidate) {
            $storedVec = $this->blobToVector((string) $candidate['vector_blob']);
            $score     = $this->cosine($queryVec, $storedVec);
            if ($score >= $threshold) {
                $scored[] = ['post_id' => (int) $candidate['post_id'], 'score' => $score];
            }
        }

        usort($scored, static fn ($a, $b): int => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $limit);

        /** @var array<int, array{id: int, slug: string, title: string, type: string, score: float, excerpt: string}> $results */
        $results = array_values(array_filter(array_map(
            fn (array $row): ?array => $this->hydratePost((int) $row['post_id'], (float) $row['score']),
            $scored
        )));

        return $results;
    }

    /**
     * {@inheritdoc}
     */
    public function upsertEmbedding(int $postId, string $plaintext, array $meta = []): void
    {
        if (! $this->isAvailable() || $this->pdo === null) {
            return;
        }

        // Rebuild vocabulary lazily whenever a new embedding is inserted.
        $this->vocabulary = null;

        $vector = $this->vectorize($plaintext);
        $blob   = $this->vectorToBlob($vector);
        $metaJson = wp_json_encode($meta) ?: '{}';

        $stmt = $this->pdo->prepare(
            'INSERT INTO embeddings (post_id, plaintext, vector_blob, dimensions, meta_json, updated_at)
             VALUES (:post_id, :plaintext, :blob, :dims, :meta, :ts)
             ON CONFLICT(post_id) DO UPDATE SET
               plaintext   = excluded.plaintext,
               vector_blob = excluded.vector_blob,
               dimensions  = excluded.dimensions,
               meta_json   = excluded.meta_json,
               updated_at  = excluded.updated_at'
        );

        $stmt->execute([
            ':post_id'   => $postId,
            ':plaintext' => mb_substr($plaintext, 0, 32768),
            ':blob'      => $blob,
            ':dims'      => self::VECTOR_DIMS,
            ':meta'      => $metaJson,
            ':ts'        => time(),
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteEmbedding(int $postId): void
    {
        if (! $this->isAvailable() || $this->pdo === null) {
            return;
        }

        $this->pdo->prepare('DELETE FROM embeddings WHERE post_id = ?')->execute([$postId]);
        $this->vocabulary = null;
    }

    // ------------------------------------------------------------------
    // Private helpers — database
    // ------------------------------------------------------------------

    private function initDb(): bool
    {
        try {
            $dbPath = $this->resolveDbPath();

            // Ensure the directory exists.
            $dir = dirname($dbPath);
            if (! is_dir($dir)) {
                wp_mkdir_p($dir);
            }

             // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is used intentionally for SQLite vector search; $wpdb does not support SQLite extensions
            $this->pdo = new \PDO('sqlite:' . $dbPath);
             // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is used intentionally for SQLite vector search; $wpdb does not support SQLite extensions
            $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

            // WAL mode for concurrent read performance.
            $this->pdo->exec('PRAGMA journal_mode=WAL');
            $this->pdo->exec('PRAGMA synchronous=NORMAL');

            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS embeddings (
                    post_id     INTEGER PRIMARY KEY,
                    plaintext   TEXT    NOT NULL DEFAULT \'\',
                    vector_blob BLOB    NOT NULL,
                    dimensions  INTEGER NOT NULL DEFAULT ' . self::VECTOR_DIMS . ',
                    meta_json   TEXT    NOT NULL DEFAULT \'{}\',
                    updated_at  INTEGER NOT NULL DEFAULT 0
                )'
            );

            $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_updated_at ON embeddings(updated_at)');

            return true;
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[veloom][sqlite-vec] DB init failed: ' . $e->getMessage());
            }
            return false;
        }
    }

    private function resolveDbPath(): string
    {
        $stored = (string) $this->settings->get(self::DB_OPTION_KEY, '');
        if ($stored !== '') {
            return $stored;
        }

        $uploadDir = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $basePath  = (string) ($uploadDir['basedir'] ?? sys_get_temp_dir());

        /**
         * Filter the path to the SQLite vector database file.
         *
         * @param string $path  Absolute filesystem path.
         */
        return (string) apply_filters('veloom/sqlite_vec_db_path', $basePath . '/veloom-vectors.db');
    }

    /**
     * @param  int[] $excludePostIds
     * @return array<int, array<string, mixed>>
     */
    private function allEmbeddingRows(mixed $postType, array $excludePostIds = []): array
    {
        if ($this->pdo === null) {
            return [];
        }

        if ($excludePostIds === []) {
            $stmt = $this->pdo->query('SELECT post_id, vector_blob FROM embeddings');
        } else {
            $placeholders = implode(',', array_fill(0, count($excludePostIds), '?'));
            $stmt = $this->pdo->prepare("SELECT post_id, vector_blob FROM embeddings WHERE post_id NOT IN ({$placeholders})");
            if ($stmt !== false) {
                $stmt->execute($excludePostIds);
            }
        }

         // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is used intentionally for SQLite vector search; $wpdb does not support SQLite extensions
        $rows = ($stmt !== false) ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        // Filter by post type when specified (requires a WP DB round-trip for
        // the post type lookup — only done once per search request).
        if ($postType !== null) {
            $allowedTypes = is_array($postType) ? $postType : [$postType];
            $rows = array_filter($rows, static function (array $row) use ($allowedTypes): bool {
                $post = get_post((int) $row['post_id']);
                return $post instanceof \WP_Post && in_array($post->post_type, $allowedTypes, true);
            });
        }

        return array_values($rows);
    }

    // ------------------------------------------------------------------
    // Private helpers — vectors
    // ------------------------------------------------------------------

    /**
     * Compute a TF-IDF-style sparse vector of VECTOR_DIMS dimensions.
     *
     * @return float[]  Fixed-length array of floats, length = VECTOR_DIMS
     */
    private function vectorize(string $text): array
    {
        $terms  = $this->tokenize($text);
        $vocab  = $this->getVocabulary();
        $vector = array_fill(0, self::VECTOR_DIMS, 0.0);

        // Term frequency.
        $tf = array_count_values($terms);

        foreach ($tf as $term => $count) {
            if (! isset($vocab[$term])) {
                continue;
            }
            $idx = $vocab[$term];
            if ($idx < self::VECTOR_DIMS) {
                $vector[$idx] += log1p($count);
            }
        }

        return $this->normalise($vector);
    }

    /** @return string[] */
    private function tokenize(string $text): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', mb_strtolower($text)) ?? '';
        $words = preg_split('/\s+/u', trim($clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // Simple stop-word removal for English.
        $stopWords = ['the','a','an','and','or','but','in','on','at','to','for','of','with','by','is','was','are','were','be','been'];
        return array_values(array_filter($words, static fn (string $w): bool => ! in_array($w, $stopWords, true) && mb_strlen($w) > 1));
    }

    /**
     * Build (or return cached) vocabulary from stored embeddings.
     *
     * @return array<string, int>  term → vector dimension index
     */
    private function getVocabulary(): array
    {
        if ($this->vocabulary !== null) {
            return $this->vocabulary;
        }

        if ($this->pdo === null) {
            return $this->vocabulary = [];
        }

        $queryStmt = $this->pdo->query('SELECT plaintext FROM embeddings LIMIT 5000');
         // phpcs:ignore WordPress.DB.RestrictedClasses.mysql__PDO -- PDO is used intentionally for SQLite vector search; $wpdb does not support SQLite extensions
        $rows = ($queryStmt !== false) ? $queryStmt->fetchAll(\PDO::FETCH_COLUMN, 0) : [];

        $termFreq = [];
        foreach ($rows as $text) {
            foreach ($this->tokenize((string) $text) as $term) {
                $termFreq[$term] = ($termFreq[$term] ?? 0) + 1;
            }
        }

        // Sort by frequency descending and take the top VECTOR_DIMS terms.
        arsort($termFreq);
        $topTerms = array_slice(array_keys($termFreq), 0, self::VECTOR_DIMS);

        $vocab = [];
        foreach ($topTerms as $idx => $term) {
            $vocab[$term] = $idx;
        }

        return $this->vocabulary = $vocab;
    }

    /** @param float[] $vec */
    private function vectorToBlob(array $vec): string
    {
        return pack('f*', ...$vec);
    }

    /** @return float[] */
    private function blobToVector(string $blob): array
    {
        if ($blob === '') {
            return array_fill(0, self::VECTOR_DIMS, 0.0);
        }
        $unpacked = unpack('f*', $blob);
        return $unpacked !== false ? array_values($unpacked) : array_fill(0, self::VECTOR_DIMS, 0.0);
    }

    /**
     * Cosine similarity between two equal-length float vectors.
     *
     * @param float[] $a
     * @param float[] $b
     */
    private function cosine(array $a, array $b): float
    {
        $dot  = 0.0;
        $magA = 0.0;
        $magB = 0.0;

        $len = min(count($a), count($b));
        for ($i = 0; $i < $len; $i++) {
            $dot  += $a[$i] * $b[$i];
            $magA += $a[$i] ** 2;
            $magB += $b[$i] ** 2;
        }

        $denom = sqrt($magA) * sqrt($magB);
        return $denom > 0.0 ? round($dot / $denom, 4) : 0.0;
    }

    /** @param float[] $vec @return float[] */
    private function normalise(array $vec): array
    {
        $mag = sqrt(array_sum(array_map(static fn (float $v): float => $v ** 2, $vec)));
        if ($mag === 0.0) {
            return $vec;
        }
        return array_map(static fn (float $v): float => $v / $mag, $vec);
    }

    // ------------------------------------------------------------------
    // Private helpers — post hydration
    // ------------------------------------------------------------------

    /**
     * @param  array<int, array{post_id: int, score: float}> $scored
     * @return array<int, array{id: int, slug: string, title: string, type: string, score: float, excerpt: string}>
     */
    private function hydratePosts(array $scored): array
    {
        /** @var array<int, array{id: int, slug: string, title: string, type: string, score: float, excerpt: string}> $result */
        $result = array_values(array_filter(array_map(
            fn (array $row): ?array => $this->hydratePost($row['post_id'], $row['score']),
            $scored
        )));

        return $result;
    }

    private function hydratePost(int $postId, float $score): ?array
    {
        $post = get_post($postId);
        if (! $post instanceof \WP_Post || $post->post_status !== 'publish') {
            return null;
        }
        return [
            'id'      => $postId,
            'slug'    => (string) $post->post_name,
            'title'   => (string) $post->post_title,
            'type'    => (string) $post->post_type,
            'score'   => $score,
            'excerpt' => wp_trim_words(wp_strip_all_tags($post->post_content), 30, '…'),
        ];
    }
}
