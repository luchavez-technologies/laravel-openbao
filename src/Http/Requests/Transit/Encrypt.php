<?php

namespace LuchTech\OpenBao\Http\Requests\Transit;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * @internal
 */
class Encrypt extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    private SensitiveParameterValue $secret;

    public function __construct(public readonly string $mount, public readonly string $key, #[SensitiveParameter] string $plaintext, public readonly ?string $context = null)
    {
        $this->secret = new SensitiveParameterValue($plaintext);
    }

    /**
     * @internal for the test fake
     */
    public function plaintext(): string
    {
        $value = $this->secret->getValue();

        return is_string($value) ? $value : '';
    }

    public function resolveEndpoint(): string
    {
        return '/'.SecretPath::mount($this->mount).'/encrypt/'.SecretPath::encode($this->key);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['plaintext' => base64_encode($this->plaintext())] + ($this->context === null ? [] : ['context' => base64_encode($this->context)]);
    }
}
