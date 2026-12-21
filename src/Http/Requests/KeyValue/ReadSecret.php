<?php

namespace LuchTech\OpenBao\Http\Requests\KeyValue;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * @internal
 */
class ReadSecret extends OpenBaoRequest
{
    protected Method $method = Method::GET;

    public function __construct(public readonly string $mount, public readonly string $path, public readonly ?int $version = null) {}

    public function resolveEndpoint(): string
    {
        return self::under($this->mount, 'data', $this->path);
    }

    /**
     * @return array<string, int>
     */
    protected function defaultQuery(): array
    {
        return $this->version === null ? [] : ['version' => $this->version];
    }
}
