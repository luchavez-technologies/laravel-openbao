<?php

namespace LuchTech\OpenBao\Http\Requests\Database;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;

/**
 * @internal
 */
class RotateStaticRole extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(public readonly string $mount, public readonly string $role) {}

    public function resolveEndpoint(): string
    {
        return '/'.SecretPath::mount($this->mount).'/rotate-role/'.SecretPath::encode($this->role);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['role' => $this->role];
    }
}
