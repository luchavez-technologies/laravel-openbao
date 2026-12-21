<?php

namespace LuchTech\OpenBao\Data;

use LuchTech\OpenBao\Support\Payload;

final class SealStatus
{
    public function __construct(
        public readonly string $type,
        public readonly bool $initialized,
        public readonly bool $sealed,
        public readonly int $threshold,
        public readonly int $shares,
        public readonly int $progress,
        public readonly string $version,
    ) {}

    public static function fromPayload(Payload $payload): self
    {
        return new self(
            type: $payload->string('type'),
            initialized: $payload->bool('initialized'),
            sealed: $payload->bool('sealed', true),
            threshold: $payload->int('t'),
            shares: $payload->int('n'),
            progress: $payload->int('progress'),
            version: $payload->string('version'),
        );
    }
}
