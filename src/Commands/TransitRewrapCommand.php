<?php

namespace LuchTech\OpenBao\Commands;

use LuchTech\OpenBao\Casts\Encrypted;
use LuchTech\OpenBao\Resources\Transit;

class TransitRewrapCommand extends TransitCommand
{
    protected $signature = 'bao:transit:rewrap
        {model : The model, e.g. Customer or App\\Models\\Customer}
        {--column=* : Only these columns (default: every column cast with Encrypted)}
        {--chunk=200 : Rows per batch}';

    protected $description = "Re-encrypt a model's Encrypted columns with the newest key version, after rotating the key";

    /** @var array<string, int> */
    private array $latest = [];

    public function handle(): int
    {
        return $this->walk();
    }

    protected function transform(Encrypted $cast, string $stored): ?string
    {
        if (! Transit::isCiphertext($stored)) {
            return null;
        }

        $latest = $this->latest[$cast->key()] ??= $cast->transit()->key($cast->key())->latestVersion;

        return str_starts_with($stored, "vault:v{$latest}:") ? null : $cast->transit()->rewrap($cast->key(), $stored);
    }
}
