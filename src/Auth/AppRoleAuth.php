<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\OpenBao;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * AppRole: a role ID and a secret ID, for servers and CI.
 */
final class AppRoleAuth implements AuthMethod
{
    use LogsIn;

    private SensitiveParameterValue $secretId;

    public function __construct(
        public readonly string $roleId,
        #[SensitiveParameter] string $secretId,
        public readonly string $mount = 'approle',
    ) {
        $this->secretId = new SensitiveParameterValue($secretId);
    }

    public function login(OpenBao $client): AuthToken
    {
        return $this->sendLogin($client, 'AppRole', $this->mount, ['role_id' => $this->roleId, 'secret_id' => $this->secretId->getValue()]);
    }

    public function identity(): string
    {
        return "approle:{$this->mount}:{$this->roleId}";
    }
}
