---
title: Artisan commands
sidebar_position: 8
---

# Artisan commands

| Command | What it does |
| --- | --- |
| `bao:status` | Shows the server, its seal state and version, and who the app is logged in as. Warns when the app uses a root token. |
| `bao:check` | Checks that every `bao://` reference resolves and every OpenBao database connection connects. Exits non-zero, so add it to your deploy script. |
| `bao:env:push STRIPE_SECRET …` | Moves `.env` values into OpenBao and leaves `bao://` references in their place. `--path`, `--mount`, `--file`, `--keep`. |
| `bao:env:pull` | Puts the real values of `bao://` references back into `.env`. Asks first; `--force` skips the question. |
| `bao:db:rotate [connection]` | Rotates a connection's database password now, then checks the app reconnects. |
| `bao:transit:encrypt Model` | Encrypts the existing plain-text values of a model's `Encrypted` columns. `--column`, `--chunk`. |
| `bao:transit:rewrap Model` | Re-encrypts them with the newest key version after a key rotation. |
| `bao:cache:clear` | Forgets cached logins, database credentials and config values. |

## In a deploy script

```bash
php artisan config:cache       # keeps bao:// references, never the secrets
php artisan bao:check          # stops the deploy if OpenBao or a secret is missing
php artisan migrate --force
```
