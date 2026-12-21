---
title: Safety and errors
sidebar_position: 10
---

# Safety and errors

## Secrets don't leak by accident

- `dd()`, `dump()`, `var_dump()`, `print_r()` and `json_encode()` show a secret's keys, never its values. Database credentials show the username, never the password.
- A secret or a set of credentials refuses to be serialized into a cache, the session or a queued job. Store the path, and read it again in the job.
- Your token and the values you write never appear in exceptions or stack traces.

## Exceptions

Every error extends `LuchTech\OpenBao\Exceptions\OpenBaoException`, which carries the method, path, HTTP status and OpenBao's error messages.

| Exception | When |
| --- | --- |
| `NotFoundException` | Nothing at that path, or the version is deleted. |
| `PermissionDeniedException` | The token's policy doesn't allow it. With a login method other than a plain token, the app first logs in again once. |
| `AuthenticationException` | Logging in failed: wrong credentials, or the auth method isn't enabled. |
| `InvalidRequestException` | OpenBao rejected the request, e.g. a check-and-set conflict or an unknown role. |
| `SealedException` | OpenBao is sealed. |
| `ConnectionException` | OpenBao couldn't be reached. |
| `ServerException` | OpenBao failed. |

```php
try {
    $stripe = Bao::get('shop/stripe');
} catch (NotFoundException) {
    // not configured yet
}
```
