<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\OpenBao;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A username and password.
 */
final class UserpassAuth implements AuthMethod
{
    use LogsIn;

    private SensitiveParameterValue $password;

    public function __construct(
        public readonly string $username,
        #[SensitiveParameter] string $password,
        public readonly string $mount = 'userpass',
    ) {
        $this->password = new SensitiveParameterValue($password);
    }

    public function login(OpenBao $client): AuthToken
    {
        return $this->sendLogin($client, 'userpass', $this->mount, ['password' => $this->password->getValue()], $this->username);
    }

    public function identity(): string
    {
        return "userpass:{$this->mount}:{$this->username}";
    }
}
