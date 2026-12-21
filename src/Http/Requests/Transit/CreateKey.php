<?php

namespace LuchTech\OpenBao\Http\Requests\Transit;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;

/**
 * @internal
 */
class CreateKey extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(public readonly string $mount, public readonly string $key, public readonly string $type = 'aes256-gcm96') {}

    public function resolveEndpoint(): string
    {
        return '/'.SecretPath::mount($this->mount).'/keys/'.SecretPath::encode($this->key);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['type' => $this->type];
    }
}
