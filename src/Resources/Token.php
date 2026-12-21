<?php

namespace LuchTech\OpenBao\Resources;

use LuchTech\OpenBao\Data\TokenInfo;
use LuchTech\OpenBao\Http\Requests\Auth\LookupSelf;
use LuchTech\OpenBao\OpenBao;

/**
 * The token this client uses.
 */
final class Token
{
    public function __construct(private readonly OpenBao $client) {}

    public function lookup(): TokenInfo
    {
        return TokenInfo::fromPayload($this->client->send(new LookupSelf));
    }
}
