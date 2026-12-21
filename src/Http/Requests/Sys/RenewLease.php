<?php

namespace LuchTech\OpenBao\Http\Requests\Sys;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;

/**
 * @internal
 */
class RenewLease extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PUT;

    public function __construct(public readonly string $leaseId, public readonly ?int $increment = null) {}

    public function resolveEndpoint(): string
    {
        return '/sys/leases/renew';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['lease_id' => $this->leaseId] + ($this->increment === null ? [] : ['increment' => $this->increment]);
    }
}
