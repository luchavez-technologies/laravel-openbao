<?php

namespace LuchTech\OpenBao\Http\Requests\Raw;

use Saloon\Contracts\Body\HasBody;
use Saloon\Traits\Body\HasStringBody;
use SensitiveParameter;
use stdClass;

/**
 * Any endpoint, with a JSON body. An empty body goes as {}: OpenBao rejects [].
 *
 * @internal
 */
class RawBodyRequest extends RawRequest implements HasBody
{
    use HasStringBody;

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function __construct(string $method, string $path, #[SensitiveParameter] private readonly array $payload)
    {
        parent::__construct($method, $path);
    }

    /**
     * @internal
     *
     * @return array<array-key, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    protected function defaultBody(): string
    {
        return (string) json_encode($this->payload === [] ? new stdClass : $this->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return ['Content-Type' => 'application/json'];
    }
}
