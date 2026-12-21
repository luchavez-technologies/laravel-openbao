---
title: Secrets in config
sidebar_position: 4
---

# Secrets in config, without writing them to disk

Write `bao://<mount>/<path>#<key>` anywhere a config value goes, and turn resolution on:

```dotenv
OPENBAO_RESOLVE_CONFIG=true
STRIPE_SECRET="bao://secret/my-shop/production#STRIPE_SECRET"
```

Anything that reads them through config gets the real values. Nothing else in your app changes. Code that calls `env()` directly, outside a config file, sees the reference instead.

## Moving existing values

```bash
php artisan bao:env:push STRIPE_SECRET MAIL_PASSWORD
```

This writes the values to OpenBao (at `<app-name>/<environment>` unless you pass `--path`), checks they were stored, and replaces them in `.env` with references. `--keep` copies without touching `.env`. `bao:env:pull` does the reverse.

`APP_KEY` and `OPENBAO_*` always stay in `.env`: the app needs them to reach OpenBao and to decrypt its cache.

## How it works

- References are replaced when the app boots. Each secret is read once, then cached (encrypted with your app key) for `OPENBAO_RESOLVE_CONFIG_TTL` seconds, 300 by default.
- `config:cache` and `optimize` keep the references as they are, so `bootstrap/cache/config.php` never holds a secret. They are resolved when the cached config loads.
- If a reference can't be read, the app refuses to boot and names the config key, rather than handing Stripe the text `bao://...`. `config:clear`, `optimize:clear`, `package:discover` and the `bao:*` commands still run, so you can repair the app, and `bao:check` lists every reference that fails (exit code 1, for a deploy gate).
- Only values read through `config()` are resolved. Code that calls `env()` directly outside a config file sees the reference itself.
- A reference to a missing key stops the app with a message naming the config key, rather than running with an empty value.

Run `php artisan bao:check` in your deploy script: it fails if any reference doesn't resolve.
