<?php

namespace LuchTech\OpenBao\Resources;

use LuchTech\OpenBao\Data\Health;
use LuchTech\OpenBao\Data\Lease;
use LuchTech\OpenBao\Data\SealStatus;
use LuchTech\OpenBao\Http\Requests\Sys\Health as HealthRequest;
use LuchTech\OpenBao\Http\Requests\Sys\RenewLease;
use LuchTech\OpenBao\Http\Requests\Sys\RevokeLease;
use LuchTech\OpenBao\Http\Requests\Sys\SealStatus as SealStatusRequest;
use LuchTech\OpenBao\OpenBao;

/**
 * The server itself: its state, and leases. health() and sealStatus() need no token.
 */
final class Sys
{
    public function __construct(private readonly OpenBao $client) {}

    /**
     * Never throws for a sealed, uninitialised or standby server: check the result instead.
     */
    public function health(): Health
    {
        return Health::fromPayload($this->client->send(new HealthRequest));
    }

    public function sealStatus(): SealStatus
    {
        return SealStatus::fromPayload($this->client->send(new SealStatusRequest));
    }

    /**
     * Extend a lease (dynamic database credentials, for example). OpenBao may grant less than asked.
     *
     * @param  int|null  $seconds  how long from now; null keeps the role's default
     */
    public function renewLease(string $leaseId, ?int $seconds = null): Lease
    {
        return Lease::fromPayload($this->client->send(new RenewLease($leaseId, $seconds)));
    }

    /**
     * End a lease now: OpenBao drops what it stands for (the database user, for example).
     */
    public function revokeLease(string $leaseId): void
    {
        $this->client->send(new RevokeLease($leaseId));
    }
}
