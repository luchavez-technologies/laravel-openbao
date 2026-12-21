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
class Decrypt extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(public readonly string $mount, public readonly string $key, public readonly string $ciphertext, public readonly ?string $context = null) {}

    public function resolveEndpoint(): string
    {
        return '/'.SecretPath::mount($this->mount).'/decrypt/'.SecretPath::encode($this->key);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['ciphertext' => $this->ciphertext] + ($this->context === null ? [] : ['context' => base64_encode($this->context)]);
    }
}
