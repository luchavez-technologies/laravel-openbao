<?php

namespace LuchTech\OpenBao\Http\Requests\KeyValue;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * @internal
 */
class DeleteLatestVersion extends OpenBaoRequest
{
    protected Method $method = Method::DELETE;

    public function __construct(public readonly string $mount, public readonly string $path) {}

    public function resolveEndpoint(): string
    {
        return self::under($this->mount, 'data', $this->path);
    }
}
