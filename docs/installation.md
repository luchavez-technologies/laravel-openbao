---
title: Installation
sidebar_position: 2
---

# Installation

```bash
composer require luchtech/laravel-openbao
```

Point the app at your OpenBao server:

```dotenv
OPENBAO_ADDR=https://bao.example.com
OPENBAO_TOKEN=...
```

A token is fine to start with. In production, give the app a proper login: see [Logging in](logging-in.md).

Publish the config file if you want to change the defaults:

```bash
php artisan vendor:publish --tag=openbao-config
```

Then check the app can reach OpenBao:

```bash
php artisan bao:status
```

## Run OpenBao on your machine

```bash
docker run --rm -p 8200:8200 openbao/openbao:2.7.4 server -dev -dev-root-token-id=dev-only-token
```

```dotenv
OPENBAO_ADDR=http://127.0.0.1:8200
OPENBAO_TOKEN=dev-only-token
```

A dev server keeps everything in memory, starts unsealed, and has a key-value store at `secret/`. Use it to try the package, never in production.

## Configuration

`config/openbao.php` holds:

| Key | What it's for |
| --- | --- |
| `default` | The connection `Bao::` uses (`OPENBAO_CONNECTION`). |
| `connections.*` | Each OpenBao server or namespace: `address`, `namespace`, `kv_mount` (where `Bao::get()` and `put()` read and write, `secret` by default), `verify` (a CA bundle path for a private certificate), timeouts and `auth`. |
| `cache` | Where logins, database credentials and config values are cached, encrypted with your app key. `refresh_before` is how many seconds before expiry they are fetched again. |
| `resolve_config` | Whether `bao://` references in config are replaced at boot, and for how long each value is cached. See [Secrets in config](config-references.md). |

Several servers or namespaces? Add connections, and pick one with `Bao::connection('ops')`.
