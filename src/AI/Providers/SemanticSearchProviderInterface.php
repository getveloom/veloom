<?php

declare(strict_types=1);

namespace TypeBlock\AI\Providers;

/**
 * Contract for semantic / vector search backends.
 *
 * Implement this interface to connect an external vector store
 * (pgvector, Pinecone, Weaviate, Qdrant, …) to the TypeBlock
 * content search pipeline.
 *
 * The built-in WordPressSearchProvider satisfies this interface
 * using standard WP_Query full-text search and requires no
 * additional infrastructure.
 */
interface SemanticSearchProviderInterface
{
    /**
     * Human-readable name reported in the /ai/config endpoint.
     */
    public function name(): string;

    /**
     * Whether this provider is fully configured and operational.
     * TypeBlock falls back to WordPressSearchProvider when this returns false.
     */
    public function isAvailable(): bool;

    /**
     * Search for content matching the given query.
     *
     * @param  string               $query      Natural-language or keyword query.
     * @param  array<string, mixed> $options    Optional hints:
     *                                           - 'post_type'  string|string[]  limit to type(s)
     *                                           - 'limit'      int              max results (default 10)
     *                                           - 'threshold'  float            min similarity 0–1 (vector only)
     * @return array<int, array{id: int, slug: string, title: string, type: string, score: float, excerpt: string}>
     */
    public function search(string $query, array $options = []): array;

    /**
     * Return the IDs of the top-N posts most semantically related to $postId.
     *
     * Falls back to tag/category overlap when no vector index is available.
     *
     * @param  int                  $postId
     * @param  array<string, mixed> $options  Optional: 'limit' int, 'post_type' string|string[]
     * @return array<int, array{id: int, slug: string, title: string, type: string, score: float}>
     */
    public function related(int $postId, array $options = []): array;

    /**
     * Store or update the embedding vector for a single post.
     * Called automatically on post save when an embedding backend is active.
     *
     * @param  int                  $postId
     * @param  string               $plaintext  Clean text representation to embed.
     * @param  array<string, mixed> $meta       Optional metadata to store alongside the vector.
     */
    public function upsertEmbedding(int $postId, string $plaintext, array $meta = []): void;

    /**
     * Delete the stored embedding for a post (called on post deletion).
     */
    public function deleteEmbedding(int $postId): void;
}
