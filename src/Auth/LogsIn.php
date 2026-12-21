<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\Exceptions\AuthenticationException;
use LuchTech\OpenBao\Exceptions\ConnectionException;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use LuchTech\OpenBao\Http\Requests\Auth\Login;
use LuchTech\OpenBao\OpenBao;

/**
 * @internal
 */
trait LogsIn
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function sendLogin(OpenBao $client, string $method, string $mount, array $credentials, ?string $name = null): AuthToken
    {
        try {
            $token = AuthToken::fromLogin($client->withToken(null)->send(new Login($mount, $credentials, $name)));
        } catch (ConnectionException $e) {
            throw $e;
        } catch (OpenBaoException $e) {
            throw AuthenticationException::failed($method, $mount, $e);
        }

        if ($token->value() === '') {
            throw AuthenticationException::failed($method, $mount, null);
        }

        return $token;
    }
}
