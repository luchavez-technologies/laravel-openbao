<?php

namespace LuchTech\OpenBao\Http\Requests\KeyValue;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * @internal
 */
class ListSecrets extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function __construct(public readonly string $mount, public readonly string $path = '') {}

    public function resolveEndpoint(): string
    {
        return self::under($this->mount, 'metadata', $this->path, allowEmpty: true);
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['list' => 'true'];
    }
}
