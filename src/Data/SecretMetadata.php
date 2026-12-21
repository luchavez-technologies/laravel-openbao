<?php

namespace LuchTech\OpenBao\Data;

use DateTimeImmutable;
use LuchTech\OpenBao\Support\Payload;

/**
 * Everything OpenBao knows about a key-value secret except its values.
 */
final class SecretMetadata
{
    /**
     * @param  array<int, SecretVersion>  $versions
     * @param  array<string, mixed>  $customMetadata
     */
    public function __construct(
        public readonly string $path,
        public readonly int $currentVersion,
        public readonly int $oldestVersion,
        public readonly int $maxVersions,
        public readonly bool $casRequired,
        public readonly ?DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $updatedAt,
        public readonly array $versions,
        public readonly array $customMetadata,
    ) {}

    public static function fromPayload(string $path, Payload $payload): self
    {
        $versions = [];
        foreach (array_keys($payload->map('versions')) as $number) {
            $versions[(int) $number] = SecretVersion::fromPayload($payload->child('versions')->child($number), (int) $number);
        }
        ksort($versions);

        return new self(
            path: $path,
            currentVersion: $payload->int('current_version'),
            oldestVersion: $payload->int('oldest_version'),
            maxVersions: $payload->int('max_versions'),
            casRequired: $payload->bool('cas_required'),
            createdAt: $payload->date('created_time'),
            updatedAt: $payload->date('updated_time'),
            versions: $versions,
            customMetadata: $payload->map('custom_metadata'),
        );
    }
}
