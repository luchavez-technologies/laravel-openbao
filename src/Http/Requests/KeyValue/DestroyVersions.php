<?php

namespace LuchTech\OpenBao\Http\Requests\KeyValue;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;

/**
 * @internal
 */
class DestroyVersions extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PUT;

    /**
     * @param  list<int>  $versions
     */
    public function __construct(public readonly string $mount, public readonly string $path, public readonly array $versions) {}

    public function resolveEndpoint(): string
    {
        return self::under($this->mount, 'destroy', $this->path);
    }

    /**
     * @return array<string, list<int>>
     */
    protected function defaultBody(): array
    {
        return ['versions' => $this->versions];
    }
}
