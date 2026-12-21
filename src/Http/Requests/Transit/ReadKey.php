<?php

namespace LuchTech\OpenBao\Http\Requests\Transit;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Enums\Method;

/**
 * @internal
 */
class ReadKey extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function __construct(public readonly string $mount, public readonly string $key) {}

    public function resolveEndpoint(): string
    {
        return '/'.SecretPath::mount($this->mount).'/keys/'.SecretPath::encode($this->key);
    }
}
