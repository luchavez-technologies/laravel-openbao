<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\Exceptions\AuthenticationException;
use LuchTech\OpenBao\OpenBao;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A signed JWT for a role: from CI (GitHub Actions OIDC), an identity provider, or a file that is refreshed for you.
 *
 * With a file, it is read again at every login, because platforms rotate those tokens.
 */
class JwtAuth implements AuthMethod
{
    use LogsIn;

    private ?SensitiveParameterValue $jwt;

    public function __construct(
        public readonly string $role,
        #[SensitiveParameter] ?string $jwt = null,
        public readonly ?string $jwtPath = null,
        public readonly string $mount = 'jwt',
    ) {
        $this->jwt = $jwt === null || $jwt === '' ? null : new SensitiveParameterValue($jwt);
    }

    public function login(OpenBao $client): AuthToken
    {
        return $this->sendLogin($client, $this->methodName(), $this->mount, ['role' => $this->role, 'jwt' => $this->readJwt()]);
    }

    public function identity(): string
    {
        return "{$this->methodName()}:{$this->mount}:{$this->role}";
    }

    protected function methodName(): string
    {
        return 'JWT';
    }

    private function readJwt(): string
    {
        $jwt = $this->jwt?->getValue();
        if (is_string($jwt)) {
            return $jwt;
        }

        $path = $this->jwtPath;

        // Kubernetes renews this file by pointing a link at a new folder and deleting the old one. PHP
        // remembers where a path led, so a long-running worker would keep looking in the deleted folder.
        clearstatcache(true);
        $contents = $path !== null && is_readable($path) ? trim((string) file_get_contents($path)) : '';

        if ($contents === '') {
            throw new AuthenticationException("No JWT to log in to OpenBao with: pass one, or a readable file (looked at '{$path}').");
        }

        return $contents;
    }
}
