---
title: Database passwords
sidebar_position: 5
---

# Database passwords that rotate without downtime

OpenBao can own your database user's password and change it on a schedule. The usual problem: the app still holds the old password, and every new connection fails until someone restarts it. This package fixes that.

## Setup

Your OpenBao operator creates a [static database role](https://openbao.org/docs/secrets/databases/) for an existing database user. Then point the connection at it:

```php
// config/database.php
'pgsql' => [
    'driver' => 'pgsql',
    'host' => env('DB_HOST'),
    'database' => env('DB_DATABASE'),
    'openbao' => ['role' => 'my-shop'],
],
```

No `DB_USERNAME` or `DB_PASSWORD` needed.

| Option | Default | |
| --- | --- | --- |
| `role` | required | The OpenBao database role. |
| `mount` | `database` | Where the database secrets engine is mounted. |
| `connection` | the default | Which connection in `config/openbao.php`. |
| `dynamic` | `false` | `true` for a dynamic role: a fresh database user per app instance, dropped when its lease ends. |
| `fallback` | `false` | `true` to connect with the connection's own `username` and `password` when OpenBao can't answer. See below. |

## What happens

1. When Laravel connects, the app asks OpenBao for the username and password, and caches them until shortly before the next rotation.
2. If the database refuses them (someone rotated early), the app fetches fresh ones and connects once more.
3. Connections already open keep working: Postgres, MySQL and SQL Server check the password only when connecting.

The integration tests prove this on a real Postgres: they rotate the password behind the app's back and check that it reconnects.

## Rotating now

```bash
php artisan bao:db:rotate pgsql
```

It rotates the password and checks that the app reconnects with the new one.

## In code

```php
$static = Bao::database()->staticCredentials('my-shop');   // ->username, ->password(), ->rotatedAt
$dynamic = Bao::database()->credentials('reporting');      // a new user, with ->leaseId and ->ttl
Bao::sys()->renewLease($dynamic->leaseId, 3600);
Bao::sys()->revokeLease($dynamic->leaseId);                // OpenBao drops the user
Bao::database()->rotate('my-shop');
```

## When OpenBao is down

By default a new database connection needs OpenBao to answer, unless the password is still cached. That is the safe choice: a stale password is no use once it has rotated.

If something else already delivers the current password to the app (a Kubernetes Secret kept in step by External Secrets, for example), turn on `fallback`:

```php
'password' => env('DB_PASSWORD'),
'openbao' => ['role' => 'app', 'fallback' => true],
```

Then, when OpenBao is unreachable, sealed or failing, the app connects with `DB_PASSWORD` and logs a warning. A refusal (403) or an unknown role still throws: those are setup mistakes, and falling back would hide them.

## Limits

- Read/write split connections (`read` and `write` keys) aren't supported yet; the app refuses them with a clear message.
- `php artisan schema:dump` reads the password from config, which no longer holds one.
