<?php

namespace LuchTech\OpenBao\Http\Requests\Sys;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * @internal
 */
class Health extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/sys/health';
    }

    /**
     * Without these, a sealed, uninitialised or standby server answers 503, 501 or 429: we want its state, not an error.
     *
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['sealedcode' => '200', 'uninitcode' => '200', 'standbycode' => '200', 'perfstandbyok' => 'true'];
    }
}
