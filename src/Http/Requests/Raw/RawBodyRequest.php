<?php

namespace LuchTech\OpenBao\Http\Requests\Raw;

use Saloon\Contracts\Body\HasBody;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;

/**
 * Any endpoint, with a JSON body. An empty body goes as {}: OpenBao rejects [].
 *
 * @internal
 */
class RawBodyRequest extends RawRequest implements HasBody
{
    use HasJsonBody;

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public function __construct(string $method, string $path, #[SensitiveParameter] private readonly array $payload)
    {
        parent::__construct($method, $path);

        if ($payload === []) {
            $this->body()->setJsonFlags(JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT);
        }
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

    /**
     * @return array<array-key, mixed>
     */
    protected function defaultBody(): array
    {
        return $this->payload;
    }
}
