<?php

namespace LuchTech\OpenBao\Http\Requests\Database;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Enums\Method;

/**
 * @internal
 */
class ReadStaticCredentials extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function __construct(public readonly string $mount, public readonly string $role) {}

    public function resolveEndpoint(): string
    {
        return '/'.SecretPath::mount($this->mount).'/static-creds/'.SecretPath::encode($this->role);
    }
}
