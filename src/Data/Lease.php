<?php

namespace LuchTech\OpenBao\Data;

use LuchTech\OpenBao\Support\Payload;

final class Lease
{
    public function __construct(
        public readonly string $id,
        public readonly int $ttl,
        public readonly bool $renewable,
    ) {}

    public static function fromPayload(Payload $response): self
    {
        return new self($response->string('lease_id'), $response->int('lease_duration'), $response->bool('renewable'));
    }
}
