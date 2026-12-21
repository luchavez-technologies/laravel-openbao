<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\Exceptions\AuthenticationException;
use LuchTech\OpenBao\OpenBao;

/**
 * A way to get a token from OpenBao.
 */
interface AuthMethod
{
    /**
     * @throws AuthenticationException
     */
    public function login(OpenBao $client): AuthToken;

    /**
     * Who this logs in as, without any secret: keys the token cache.
     */
    public function identity(): string;
}
