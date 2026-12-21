<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\OpenBao;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A token you already have. Nothing to log in to.
 */
final class TokenAuth implements AuthMethod
{
    private SensitiveParameterValue $token;

    public function __construct(#[SensitiveParameter] string $token)
    {
        $this->token = new SensitiveParameterValue($token);
    }

    public function login(OpenBao $client): AuthToken
    {
        $token = $this->token->getValue();

        return new AuthToken(is_string($token) ? $token : '');
    }

    public function identity(): string
    {
        return 'token';
    }
}
