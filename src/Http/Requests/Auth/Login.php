<?php

namespace LuchTech\OpenBao\Http\Requests\Auth;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * POST auth/{mount}/login[/{name}] with credentials. Never sent with a token.
 *
 * @internal
 */
class Login extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    private SensitiveParameterValue $credentials;

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function __construct(public readonly string $mount, #[SensitiveParameter] array $credentials, public readonly ?string $name = null)
    {
        $this->credentials = new SensitiveParameterValue($credentials);
    }

    public function resolveEndpoint(): string
    {
        return '/auth/'.SecretPath::mount($this->mount).'/login'.($this->name === null ? '' : '/'.SecretPath::encode($this->name));
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        /** @var array<string, mixed> $credentials */
        $credentials = $this->credentials->getValue();

        return $credentials;
    }
}
