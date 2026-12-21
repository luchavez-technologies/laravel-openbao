<?php

namespace LuchTech\OpenBao\Data;

use LuchTech\OpenBao\Support\Payload;

final class Health
{
    public function __construct(
        public readonly bool $initialized,
        public readonly bool $sealed,
        public readonly bool $standby,
        public readonly string $version,
        public readonly ?string $clusterName,
    ) {}

    public static function fromPayload(Payload $payload): self
    {
        return new self(
            initialized: $payload->bool('initialized'),
            sealed: $payload->bool('sealed', true),
            standby: $payload->bool('standby'),
            version: $payload->string('version'),
            clusterName: $payload->nullableString('cluster_name'),
        );
    }

    /**
     * Initialised and unsealed: it can serve reads and writes.
     */
    public function isReady(): bool
    {
        return $this->initialized && ! $this->sealed;
    }
}
