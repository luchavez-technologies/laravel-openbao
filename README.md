# OpenBao for Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/luchtech/laravel-openbao.svg?style=flat-square)](https://packagist.org/packages/luchtech/laravel-openbao)
[![Tests](https://img.shields.io/github/actions/workflow/status/luchavez-technologies/laravel-openbao/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/luchavez-technologies/laravel-openbao/actions?query=workflow%3Arun-tests+branch%3Amain)
[![Real OpenBao](https://img.shields.io/github/actions/workflow/status/luchavez-technologies/laravel-openbao/integration.yml?branch=main&label=real%20OpenBao&style=flat-square)](https://github.com/luchavez-technologies/laravel-openbao/actions?query=workflow%3Aintegration+branch%3Amain)
[![PHPStan](https://img.shields.io/github/actions/workflow/status/luchavez-technologies/laravel-openbao/phpstan.yml?branch=main&label=PHPStan%20max&style=flat-square)](https://github.com/luchavez-technologies/laravel-openbao/actions?query=workflow%3APHPStan+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/luchtech/laravel-openbao.svg?style=flat-square)](https://packagist.org/packages/luchtech/laravel-openbao)

A fluent Laravel client for [OpenBao](https://openbao.org): stored secrets, database passwords that rotate without taking your app down, logging in from Kubernetes, encryption as a service, and a test fake.

> **Work in progress.** Nothing is released yet. Follow the repo to hear when `v0.1.0` lands.

## A first look

The core client works on its own, with or without Laravel:

```php
use LuchTech\OpenBao\OpenBao;

$bao = OpenBao::make('https://bao.example.com', token: $token);

$bao->kv()->put('myapp/stripe', ['secret' => $value]);
$bao->kv()->get('myapp/stripe')->get('secret');
$bao->kv()->get('myapp/stripe', version: 2);
$bao->kv()->patch('myapp/stripe', ['webhook' => $hook]);   // keeps the other keys
$bao->kv()->list('myapp');                                // ['stripe', 'mail/']
$bao->kv()->find('myapp/missing');                        // null

$bao->sys()->health()->isReady();
```

In Laravel, set `OPENBAO_ADDR` and a login, then use the `Bao` facade:

```dotenv
OPENBAO_ADDR=https://bao.example.com
OPENBAO_AUTH=kubernetes        # or token, approle, jwt, userpass
OPENBAO_ROLE=my-app
```

```php
use LuchTech\OpenBao\Facades\Bao;

Bao::kv()->get('myapp/stripe')->get('secret');
Bao::connection('ops')->sys()->health();
```

Logins are cached (encrypted with your app key) until shortly before they expire, and done again by themselves if OpenBao revokes the token.

Database passwords that OpenBao rotates, and encryption where the key never leaves OpenBao:

```php
$db = Bao::database()->staticCredentials('app');        // $db->username, $db->password()
$ro = Bao::database()->credentials('reporting');        // a new user, with a lease to renew or revoke

$ciphertext = Bao::transit()->encrypt('payments', '4242 4242 4242 4242');   // vault:v1:...
Bao::transit()->decrypt('payments', $ciphertext);

// Or let Eloquent do it: the column only ever holds ciphertext.
protected function casts(): array
{
    return ['card_number' => Encrypted::using('payments')];
}
```

### Database passwords that rotate without downtime

Point a connection at an OpenBao static role. The app asks OpenBao for the username and password when it connects, and caches them until shortly before the next rotation. If the database refuses them anyway (someone rotated early), it fetches fresh ones and connects again, instead of failing until a restart.

```php
// config/database.php
'pgsql' => [
    'driver' => 'pgsql',
    'host' => env('DB_HOST'),
    'database' => env('DB_DATABASE'),
    'openbao' => ['role' => 'app'],   // mount, connection and 'dynamic' => true are optional
],
```

Connections already open keep working: Postgres and MySQL check the password only when connecting.

### Secrets in config, without writing them to disk

```dotenv
OPENBAO_RESOLVE_CONFIG=true
```

```php
// config/services.php
'stripe' => ['secret' => 'bao://secret/myapp/stripe#secret'],
```

References are replaced when the app boots (each secret read once, then cached encrypted for 5 minutes). `config:cache` and `optimize` keep the references as they are, so `bootstrap/cache/config.php` never holds a secret.

### Artisan commands

| Command | What it does |
| --- | --- |
| `bao:status` | The server, its seal state and version, and who the app is logged in as (warns about a root token). |
| `bao:check` | Every `bao://` reference resolves and every OpenBao database connection connects. Exits non-zero, so it can gate a deploy. |
| `bao:env:push STRIPE_SECRET MAIL_PASSWORD` | Moves `.env` values into OpenBao and leaves `bao://` references in their place. Refuses `APP_KEY` and `OPENBAO_*`, which the app needs to reach OpenBao. |
| `bao:env:pull` | The reverse: puts the real values back into `.env` (asks first, because they're written as plain text). |
| `bao:db:rotate` | Rotates a connection's database password now, then proves the app reconnects. |
| `bao:transit:encrypt Customer` | Encrypts the existing plain-text values of a model's `Encrypted` columns. |
| `bao:transit:rewrap Customer` | Re-encrypts them with the newest key version after you rotate the key. |
| `bao:cache:clear` | Forgets cached logins, database credentials and config values. |

In tests, swap in an in-memory OpenBao that behaves like the real one:

```php
$bao = Bao::fake(['secret' => ['myapp/stripe' => ['secret' => 'sk_test']]]);

// ... run your code ...

$bao->assertWritten('myapp/stripe', fn (array $values) => $values['secret'] === 'sk_new');
```

Secrets are hard to leak by accident: `dd()`, `var_dump()` and `json_encode()` show a secret's keys but never its values, a secret refuses to be serialized into a cache or a queued job, and errors never carry your token.

Every error is a typed exception: `NotFoundException`, `PermissionDeniedException`, `SealedException`, `InvalidRequestException`, `ServerException`, `ConnectionException`, all extending `OpenBaoException`.

Tested against real OpenBao servers (2.7 and 2.6) on every change.

Made by [LuchTech Web Development Services](https://github.com/luchavez-technologies), the team behind [LaraKube Cloud](https://cloud.larakube.app), where we run OpenBao in production.

## License

The MIT License (MIT). See [License File](LICENSE.md).
