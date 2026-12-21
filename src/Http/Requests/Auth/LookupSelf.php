<?php

namespace LuchTech\OpenBao\Http\Requests\Auth;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * @internal
 */
class LookupSelf extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/auth/token/lookup-self';
    }
}
