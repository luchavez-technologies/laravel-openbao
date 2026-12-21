<?php

namespace LuchTech\OpenBao\Data;

use LuchTech\OpenBao\Support\Payload;

final class TransitKey
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly int $latestVersion,
        public readonly int $minDecryptionVersion,
        public readonly bool $deletionAllowed,
        public readonly bool $exportable,
    ) {}

    public static function fromPayload(string $name, Payload $response): self
    {
        $data = $response->child('data');

        return new self($name, $data->string('type'), $data->int('latest_version'), $data->int('min_decryption_version'), $data->bool('deletion_allowed'), $data->bool('exportable'));
    }
}
