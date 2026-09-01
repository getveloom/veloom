<?php

declare(strict_types=1);

namespace Veloom\Contracts;

/**
 * Value object representing a versioned content contract.
 *
 * A content contract defines the expected shape of a post type's API response:
 * its fields, their types, which are required, and which are nullable.
 * Contracts are inferred automatically from the live site but can also be
 * user-defined and pinned to a specific version.
 *
 * Contracts are identified by a SHA-256 fingerprint of their canonical JSON
 * representation, enabling deterministic breaking-change detection.
 */
final class ContentContract
{
    /**
     * @param string                        $postType   WordPress post type slug (e.g. 'post', 'product')
     * @param string                        $version    Semver-style version string of the contract (e.g. '1.0.0')
     * @param array<string, array<string, mixed>> $fields     Field definitions: name → { type, required, nullable, description }
     * @param string                        $createdAt  ISO 8601 timestamp of when this contract was captured
     */
    public function __construct(
        public readonly string $postType,
        public readonly string $version,
        public readonly array $fields,
        public readonly string $createdAt,
    ) {
    }

    /**
     * Returns a stable SHA-256 fingerprint of the contract's field definitions.
     * Used for breaking-change detection across versions.
     */
    public function fingerprint(): string
    {
        $canonical = $this->fields;
        ksort($canonical);
        return hash('sha256', (string) json_encode($canonical, JSON_UNESCAPED_SLASHES));
    }

    /**
     * Serialise to an array for storage and API delivery.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'post_type'   => $this->postType,
            'version'     => $this->version,
            'fingerprint' => $this->fingerprint(),
            'fields'      => $this->fields,
            'created_at'  => $this->createdAt,
        ];
    }

    /**
     * Re-hydrate a contract from a stored array.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            postType:  (string) ($data['post_type'] ?? ''),
            version:   (string) ($data['version']   ?? '1.0.0'),
            fields:    is_array($data['fields'] ?? null) ? $data['fields'] : [],
            createdAt: (string) ($data['created_at'] ?? gmdate('c')),
        );
    }
}
