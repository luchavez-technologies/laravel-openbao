<?php

namespace LuchTech\OpenBao\Data;

use DateTimeImmutable;
use LuchTech\OpenBao\Support\Payload;

/**
 * What OpenBao knows about the token in use. Never includes the token itself.
 */
final class TokenInfo
{
    /**
     * @param  list<string>  $policies
     */
    public function __construct(
        public readonly string $displayName,
        public readonly array $policies,
        public readonly int $ttl,
        public readonly bool $renewable,
        public readonly ?DateTimeImmutable $expiresAt,
        public readonly ?string $entityId,
    ) {}

    public static function fromPayload(Payload $response): self
    {
        $data = $response->child('data');

        return new self($data->string('display_name'), $data->strings('policies'), $data->int('ttl'), $data->bool('renewable'), $data->date('expire_time'), $data->nullableString('entity_id'));
    }

    public function isRoot(): bool
    {
        return in_array('root', $this->policies, true);
    }
}
