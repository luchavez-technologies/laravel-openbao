<p align="center">
  <img src="https://raw.githubusercontent.com/luchavez-technologies/laravel-openbao/main/art/hero.png" alt="OpenBao for Laravel: keep secrets out of your .env and your database, and rotate passwords without downtime" width="100%">
</p>

<p align="center">
  <a href="https://packagist.org/packages/luchtech/laravel-openbao"><img src="https://img.shields.io/packagist/v/luchtech/laravel-openbao.svg?style=flat-square&label=version&include_prereleases" alt="Latest version"></a>
  <a href="https://packagist.org/packages/luchtech/laravel-openbao"><img src="https://img.shields.io/packagist/dt/luchtech/laravel-openbao.svg?style=flat-square" alt="Total downloads"></a>
  <a href="https://github.com/luchavez-technologies/laravel-openbao/actions/workflows/run-tests.yml?query=branch%3Amain"><img src="https://img.shields.io/github/actions/workflow/status/luchavez-technologies/laravel-openbao/run-tests.yml?branch=main&label=tests&style=flat-square" alt="Tests"></a>
  <a href="https://github.com/luchavez-technologies/laravel-openbao/actions/workflows/integration.yml?query=branch%3Amain"><img src="https://img.shields.io/github/actions/workflow/status/luchavez-technologies/laravel-openbao/integration.yml?branch=main&label=real%20OpenBao%20%2B%20Postgres&style=flat-square" alt="Tested against a real OpenBao and Postgres"></a>
  <a href="https://github.com/luchavez-technologies/laravel-openbao/actions/workflows/phpstan.yml?query=branch%3Amain"><img src="https://img.shields.io/github/actions/workflow/status/luchavez-technologies/laravel-openbao/phpstan.yml?branch=main&label=PHPStan%20max&style=flat-square" alt="PHPStan at max level"></a>
  <br>
  <img src="https://img.shields.io/badge/PHP-8.3%20%7C%208.4%20%7C%208.5-777bb4?style=flat-square" alt="PHP 8.3, 8.4 and 8.5">
  <img src="https://img.shields.io/badge/Laravel-12%20%7C%2013-blue?style=flat-square" alt="Laravel 12 and 13">
  <img src="https://img.shields.io/badge/OpenBao-2.6%20%7C%202.7-teal?style=flat-square" alt="OpenBao 2.6 and 2.7">
  <a href="LICENSE.md"><img src="https://img.shields.io/github/license/luchavez-technologies/laravel-openbao?style=flat-square" alt="MIT licence"></a>
</p>

**A fluent Laravel client for [OpenBao](https://openbao.org).** Read secrets with a facade. Give your database a password that rotates itself without taking the app down. Encrypt customer data with a key your server never sees. Test all of it with `Bao::fake()`.

```php
// A secret, not an .env line
Bao::get('shop/stripe')->get('secret');

// A database password that rotates itself (config/database.php)
'openbao' => ['role' => 'app'],

// A column only OpenBao can read (a model's casts)
'tax_id' => Encrypted::using('customers'),
```

> [!NOTE]
> **Featured on Laravel News:** [OpenBao for Laravel: database passwords that rotate without taking your app down](https://laravel-news.com/community/openbao-for-laravel-database-passwords-that-rotate-without-taking-your-app-down-20655).

> [!TIP]
> **Built by the team behind [LaraKube Cloud](https://cloud.larakube.app), which runs on it in production:** its own secrets and its own Postgres password come through this package. OpenBao already guards the production secrets on the clusters we run. This package grew out of a real incident there: a database password rotated, nothing told the app, and Postgres refused every new connection until someone restarted it. The [rotation test](tests/Integration/RotationTest.php) reproduces that failure on a real Postgres in CI, and proves the package recovers by itself.

---

**Full documentation:** [docs/](docs/index.md)

- [Why OpenBao, and not the database or `.env`?](#why-openbao-and-not-the-database-or-env)
- [Installation](#installation)
- [Run OpenBao on your machine in one line](#run-openbao-on-your-machine-in-one-line)
- [Everyday examples](#everyday-examples)
- [Artisan commands](#artisan-commands)
- [Logging in](#logging-in)
- [Testing your app](#testing-your-app)
- [Safety built in](#safety-built-in)

## Why OpenBao, and not the database or `.env`?

Most Laravel apps keep secrets in two places: `.env`, and a column such as `users.stripe_token` or `teams.shopify_access_token`. Both work until the day something leaks.

| | In `.env` or a database column | In OpenBao |
| --- | --- | --- |
| **A leaked database dump or backup** | Every customer's tokens leak with it. Laravel's `encrypted` cast helps only while `APP_KEY` stays secret, and `APP_KEY` sits in the `.env` on the same server. | The dump holds `vault:v1:…` ciphertext and paths. The key never leaves OpenBao. |
| **Who can read it** | Anyone who can read the table, or the file: every developer with production database access, every support tool. | Per-app policies: the web app reads `shop/*`, the reporting job reads nothing secret. |
| **Who read it, and when** | No record. | Every read and write in OpenBao's audit log. |
| **Rotating a password** | Edit `.env`, redeploy, hope nothing cached the old one. | OpenBao rotates it on a schedule, and this package reconnects by itself. |
| **A staging copy of production** | Copies the secrets too. | Staging logs in with its own role and sees only staging paths. |
| **Database users** | One shared password, forever. | Optionally a fresh user per app instance, which OpenBao drops when its lease ends. |

[OpenBao](https://openbao.org) is the open-source community fork of HashiCorp Vault, created after Vault moved to the Business Source License. It is MPL-2.0, hosted by the Linux Foundation's [OpenSSF](https://openssf.org), and free to self-host: there is no paid edition.

## Installation

```bash
composer require luchtech/laravel-openbao
```

```dotenv
OPENBAO_ADDR=https://bao.example.com
OPENBAO_TOKEN=...        # or a proper login, see "Logging in"
```

Publish the config if you want to change the defaults:

```bash
php artisan vendor:publish --tag=openbao-config
```

## Run OpenBao on your machine in one line

```bash
docker run --rm -p 8200:8200 openbao/openbao:2.7.4 server -dev -dev-root-token-id=dev-only-token
```

```dotenv
OPENBAO_ADDR=http://127.0.0.1:8200
OPENBAO_TOKEN=dev-only-token
```

A dev server keeps everything in memory and starts unsealed with a key-value store at `secret/`. Use it to try the package, never in production.

## Everyday examples

### Your Stripe key and mail password, out of `.env`

Move them with one command:

```bash
php artisan bao:env:push STRIPE_SECRET MAIL_PASSWORD
```

Your `.env` now holds references instead of keys:

```dotenv
OPENBAO_RESOLVE_CONFIG=true
STRIPE_SECRET="bao://secret/my-shop/production#STRIPE_SECRET"
MAIL_PASSWORD="bao://secret/my-shop/production#MAIL_PASSWORD"
```

Anything that reads them through config still gets the real values: `config('cashier.secret')`, `config('mail.mailers.smtp.password')`. Nothing else in your app changes. Code that calls `env()` directly, outside a config file, sees the reference instead. References are resolved when the app boots, each secret is read once and then cached (encrypted) for five minutes. `config:cache` and `optimize` keep the references as they are, so `bootstrap/cache/config.php` never holds a secret.

### Your customers' API tokens, out of your database

The token a customer pasted when they connected their Shopify store, or the OAuth token from "Connect your Google account":

```php
use LuchTech\OpenBao\Facades\Bao;

// When they connect
Bao::put("teams/{$team->id}/shopify", [
    'access_token' => $request->input('access_token'),
    'shop' => $request->input('shop'),
]);

// When a job syncs their orders
$shopify = Bao::get("teams/{$team->id}/shopify");
Http::withToken($shopify->get('access_token'))->get(...);

// When they disconnect
Bao::kv()->purge("teams/{$team->id}/shopify");
```

Every write keeps the previous version, so a bad update is one call away from undone:

```php
Bao::patch("teams/{$team->id}/shopify", ['access_token' => $new]);   // keeps 'shop'
Bao::get("teams/{$team->id}/shopify", version: 1);                   // what it was before
Bao::find("teams/{$team->id}/stripe");                               // null if never connected
```

### Tax IDs, bank accounts and other personal data, encrypted

```php
use LuchTech\OpenBao\Casts\Encrypted;

class Customer extends Model
{
    protected function casts(): array
    {
        return [
            'tax_id' => Encrypted::using('customers'),
            'iban' => Encrypted::using('customers'),
        ];
    }
}

$customer->tax_id = '123-45-6789';    // stored as vault:v1:…
$customer->tax_id;                    // '123-45-6789'
```

The encryption key lives in OpenBao and never reaches your server, so a database dump alone reveals nothing. Already have plain-text rows? `php artisan bao:transit:encrypt Customer` encrypts them in place. Rotated the key? `php artisan bao:transit:rewrap Customer` moves every row to the new version.

Each encrypt or decrypt is a request to OpenBao, so use it for sensitive fields, not for columns you show 500 times on one page.

### A database password that rotates itself

Ask your operator for an OpenBao [static database role](https://openbao.org/docs/secrets/databases/) (OpenBao then owns the password of an existing database user), and point your connection at it:

```php
// config/database.php
'pgsql' => [
    'driver' => 'pgsql',
    'host' => env('DB_HOST'),
    'database' => env('DB_DATABASE'),
    'openbao' => ['role' => 'my-shop'],
],
```

No `DB_PASSWORD` anywhere. The app fetches the credentials when it connects and caches them until shortly before the next rotation. If the database refuses them anyway (someone rotated early), it fetches fresh ones and reconnects once, instead of failing every request until a restart. Connections already open keep working, because Postgres and MySQL check the password only when connecting.

Want a fresh database user per app instance, dropped automatically when it stops? Use a dynamic role: `'openbao' => ['role' => 'reporting', 'dynamic' => true]`. Already deliver the password another way too? Add `'fallback' => true` and the app connects with `DB_PASSWORD` while OpenBao is down.

### Endpoints without a method

```php
Bao::request('POST', 'sys/mounts/team', ['type' => 'kv', 'options' => ['version' => '2']]);
Bao::request('GET', 'sys/policies/acl/app');
```

### Anything else, in plain PHP

The client works without Laravel too:

```php
use LuchTech\OpenBao\OpenBao;

$bao = OpenBao::make('https://bao.example.com', token: $token);

$bao->list('teams');                                // ['1/', '2/', ...]
$bao->database()->staticCredentials('my-shop');           // ->username, ->password()
$bao->transit()->encrypt('customers', '123-45-6789');
$bao->sys()->health()->isReady();
$bao->request('GET', 'sys/mounts');
```

## Artisan commands

| Command | What it does |
| --- | --- |
| `bao:status` | Shows the server, its seal state and version, and who the app is logged in as. Warns when the app uses a root token. |
| `bao:check` | Checks that every `bao://` reference resolves and every OpenBao database connection connects. Exits non-zero, so add it to your deploy script before the app goes live. |
| `bao:env:push STRIPE_SECRET …` | Moves `.env` values into OpenBao and leaves `bao://` references in their place. Refuses `APP_KEY` and `OPENBAO_*`, which the app needs to reach OpenBao. |
| `bao:env:pull` | The reverse: puts the real values back into `.env`. Asks first, since they're written as plain text. |
| `bao:db:rotate` | Rotates a connection's database password now, then proves the app reconnects. |
| `bao:transit:encrypt Customer` | Encrypts the existing plain-text values of a model's `Encrypted` columns. |
| `bao:transit:rewrap Customer` | Re-encrypts them with the newest key version after a key rotation. |
| `bao:cache:clear` | Forgets cached logins, database credentials and config values. |

## Logging in

A root token is fine on your laptop. In production, give the app a login that only reaches its own paths:

| Where the app runs | `OPENBAO_AUTH` | Settings |
| --- | --- | --- |
| Kubernetes | `kubernetes` | `OPENBAO_ROLE`. The pod logs in with its own ServiceAccount token: nothing secret to configure. |
| A VPS, Forge, Docker | `approle` | `OPENBAO_ROLE_ID`, `OPENBAO_SECRET_ID` |
| CI (GitHub Actions OIDC) or another identity provider | `jwt` | `OPENBAO_ROLE`, plus `OPENBAO_JWT` or `OPENBAO_JWT_PATH` |
| A person, for scripts | `userpass` | `OPENBAO_USERNAME`, `OPENBAO_PASSWORD` |
| Your laptop | `token` | `OPENBAO_TOKEN` |

Tokens are cached (encrypted with your app key) until shortly before they expire. If OpenBao revokes one early, the next request logs in again by itself. Several OpenBao servers or namespaces? Add connections in `config/openbao.php` and use `Bao::connection('ops')`.

## Testing your app

`Bao::fake()` swaps in an in-memory OpenBao that behaves like the real one: versions, check-and-set, deletes, transit, database roles, leases.

```php
use LuchTech\OpenBao\Facades\Bao;

it('stores the Shopify token when a team connects', function () {
    $bao = Bao::fake();

    $this->post('/integrations/shopify', ['access_token' => 'shpat_123', 'shop' => 'acme'])
        ->assertRedirect();

    $bao->assertWritten('teams/1/shopify', fn (array $values) => $values['access_token'] === 'shpat_123');
});

it('reads the Stripe key', function () {
    Bao::fake(['secret' => ['shop/stripe' => ['secret' => 'sk_test_123']]]);
    // ...
});

it('reconnects after a rotation', function () {
    Bao::fake()->withDatabaseRole('my-shop', 'shop_user', 'first-password');
    // ...
});
```

## Safety built in

- **Secrets don't leak by accident:** `dd()`, `dump()`, `var_dump()`, `print_r()` and `json_encode()` show a secret's keys, never its values.
- **No accidental persistence:** a secret or a password refuses to be serialized into a cache, the session or a queued job. Store the path, and read it again in the job.
- **Errors carry no secrets:** your token and the values you write never appear in exceptions or stack traces.
- **Typed exceptions:** `NotFoundException`, `PermissionDeniedException`, `SealedException`, `InvalidRequestException`, `AuthenticationException`, `ConnectionException`, and `ServerException`, all extending `OpenBaoException`.
- **Tested against real servers:** every change runs against real OpenBao 2.7 and 2.6 servers and a real Postgres, as well as 3 PHP versions × Laravel 12 and 13 × Linux and Windows, with PHPStan at its strictest level.

## Credits

<a href="https://github.com/luchavez-technologies"><img src="https://raw.githubusercontent.com/luchavez-technologies/laravel-openbao/main/art/luchtech.png" alt="LuchTech" width="64" align="left"></a>

Made by [LuchTech Web Development Services](https://github.com/luchavez-technologies), the team behind [LaraKube Cloud](https://cloud.larakube.app).
<br clear="left">

OpenBao is a trademark of its respective owners; this package is not affiliated with or endorsed by the OpenBao project.

## Security

Found a vulnerability? Please report it privately, as described in [our security policy](.github/SECURITY.md).

## License

The MIT License (MIT). See [License File](LICENSE.md).
