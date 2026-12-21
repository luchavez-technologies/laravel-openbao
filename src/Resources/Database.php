<?php

namespace LuchTech\OpenBao\Resources;

use LuchTech\OpenBao\Data\DatabaseCredentials;
use LuchTech\OpenBao\Http\Requests\Database\GenerateCredentials;
use LuchTech\OpenBao\Http\Requests\Database\ReadStaticCredentials;
use LuchTech\OpenBao\Http\Requests\Database\RotateStaticRole;
use LuchTech\OpenBao\OpenBao;

/**
 * A database secrets engine (`database/`).
 */
final class Database
{
    public function __construct(
        private readonly OpenBao $client,
        public readonly string $mount = 'database',
    ) {}

    /**
     * The current password of a static role: the same user, its password rotated by OpenBao.
     */
    public function staticCredentials(string $role): DatabaseCredentials
    {
        return DatabaseCredentials::fromStatic($role, $this->client->send(new ReadStaticCredentials($this->mount, $role)));
    }

    /**
     * A new user for a dynamic role. It is dropped when the lease ends: renew or revoke it with sys().
     */
    public function credentials(string $role): DatabaseCredentials
    {
        return DatabaseCredentials::fromLease($role, $this->client->send(new GenerateCredentials($this->mount, $role)));
    }

    /**
     * Rotate a static role's password now. Anything holding the old one must read it again.
     */
    public function rotate(string $role): void
    {
        $this->client->send(new RotateStaticRole($this->mount, $role));
    }
}
