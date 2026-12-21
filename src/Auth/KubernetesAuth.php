<?php

namespace LuchTech\OpenBao\Auth;

/**
 * A pod logs in with its own ServiceAccount token. Nothing secret to configure: only the role.
 */
final class KubernetesAuth extends JwtAuth
{
    public const SERVICE_ACCOUNT_TOKEN = '/var/run/secrets/kubernetes.io/serviceaccount/token';

    public function __construct(string $role, ?string $jwtPath = null, string $mount = 'kubernetes')
    {
        parent::__construct($role, null, $jwtPath ?? self::SERVICE_ACCOUNT_TOKEN, $mount);
    }

    protected function methodName(): string
    {
        return 'Kubernetes';
    }
}
