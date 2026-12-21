<?php

namespace LuchTech\OpenBao\Http\Requests\Sys;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * @internal
 */
class SealStatus extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/sys/seal-status';
    }
}
