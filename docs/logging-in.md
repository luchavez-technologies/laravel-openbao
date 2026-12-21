---
title: Logging in
sidebar_position: 7
---

# Logging in

A root token is fine on your laptop. In production, give the app a login that only reaches its own paths.

| Where the app runs | `OPENBAO_AUTH` | Settings |
| --- | --- | --- |
| Kubernetes | `kubernetes` | `OPENBAO_ROLE`. The pod logs in with its own ServiceAccount token: nothing secret to configure. |
| A VPS, Forge, Docker | `approle` | `OPENBAO_ROLE_ID`, `OPENBAO_SECRET_ID` |
| CI or another identity provider | `jwt` | `OPENBAO_ROLE`, plus `OPENBAO_JWT` or `OPENBAO_JWT_PATH` |
| A person, for scripts | `userpass` | `OPENBAO_USERNAME`, `OPENBAO_PASSWORD` |
| Your laptop | `token` | `OPENBAO_TOKEN` |

`OPENBAO_AUTH_MOUNT` sets the mount when it isn't the default (`approle`, `kubernetes`, `jwt`, `userpass`).

## How tokens are kept

- A login's token is cached, encrypted with your app key, until shortly before it expires.
- If OpenBao refuses a token early (revoked, or the policy changed), the next request logs in again and retries once.
- Kubernetes and JWT logins read their token file again at every login, because platforms rotate it.
- `php artisan bao:cache:clear` forgets every cached login.

## Without Laravel

```php
use LuchTech\OpenBao\Auth\AppRoleAuth;
use LuchTech\OpenBao\OpenBao;

$bao = OpenBao::make('https://bao.example.com')
    ->authenticate(new AppRoleAuth($roleId, $secretId));
```

The client logs in now, and again by itself when the token stops working.
