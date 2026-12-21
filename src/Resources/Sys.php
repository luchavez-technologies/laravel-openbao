<?php

namespace LuchTech\OpenBao\Resources;

use LuchTech\OpenBao\Data\Health;
use LuchTech\OpenBao\Data\SealStatus;
use LuchTech\OpenBao\Http\Requests\Sys\Health as HealthRequest;
use LuchTech\OpenBao\Http\Requests\Sys\SealStatus as SealStatusRequest;
use LuchTech\OpenBao\OpenBao;

/**
 * The server's own state. Neither call needs a token.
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
}
