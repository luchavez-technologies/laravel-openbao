<?php

namespace LuchTech\OpenBao\Data;

use DateTimeImmutable;
use LuchTech\OpenBao\Support\Payload;

/**
 * One version of a key-value secret: when it was written, and whether it is deleted or destroyed.
 */
final class SecretVersion
{
    /**
     * @param  array<string, mixed>  $customMetadata
     */
    public function __construct(
        public readonly int $version,
        public readonly ?DateTimeImmutable $createdAt = null,
        public readonly ?DateTimeImmutable $deletedAt = null,
        public readonly bool $destroyed = false,
        public readonly array $customMetadata = [],
    ) {}

    public static function fromPayload(Payload $payload, int $version = 0): self
    {
        return new self(
            version: $payload->int('version', $version),
            createdAt: $payload->date('created_time'),
            deletedAt: $payload->date('deletion_time'),
            destroyed: $payload->bool('destroyed'),
            customMetadata: $payload->map('custom_metadata'),
        );
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }
}
