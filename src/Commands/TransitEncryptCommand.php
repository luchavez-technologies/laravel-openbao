<?php

namespace LuchTech\OpenBao\Commands;

use LuchTech\OpenBao\Casts\Encrypted;
use LuchTech\OpenBao\Resources\Transit;

class TransitEncryptCommand extends TransitCommand
{
    protected $signature = 'bao:transit:encrypt
        {model : The model, e.g. Customer or App\\Models\\Customer}
        {--column=* : Only these columns (default: every column cast with Encrypted)}
        {--chunk=200 : Rows per batch}';

    protected $description = 'Encrypt the existing plain-text values of a model\'s Encrypted columns';

    public function handle(): int
    {
        return $this->walk();
    }

    protected function transform(Encrypted $cast, string $stored): ?string
    {
        return Transit::isCiphertext($stored) ? null : $cast->transit()->encrypt($cast->key(), $stored);
    }
}
