---
title: Other endpoints
sidebar_position: 8
---

# Other endpoints

The client has methods for secrets, the database engine, transit, tokens and health. For anything else (mounts, policies, auth roles, audit devices), call the endpoint yourself:

```php
use LuchTech\OpenBao\Facades\Bao;

$mounts = Bao::request('GET', 'sys/mounts');

Bao::request('POST', 'sys/mounts/team', ['type' => 'kv', 'options' => ['version' => '2']]);

Bao::request('PUT', 'sys/policies/acl/app', ['policy' => 'path "secret/data/app/*" { capabilities = ["read"] }']);

Bao::request('DELETE', 'sys/mounts/team');
```

- The path is relative to `/v1`; a leading `/v1/` is accepted too.
- It returns the decoded JSON, or `[]` when OpenBao answers with no content.
- Leave out the body to send none; pass `[]` to send `{}`.
- It logs in, retries a refused login once and throws the same exceptions as every other call (see [Safety and errors](./safety.md)).
- On a named connection: `Bao::connection('admin')->request(...)`.

In tests, `Bao::fake()` answers these too (see [Testing your app](./testing.md)).
