# Changelog

All notable changes to `laravel-openbao` will be documented in this file.

## v0.1.1 - 2026-12-21

**Fixed**

- A database connection whose `openbao` setting is removed while the app runs now connects as usual, instead of failing with a `TypeError`. Found while moving LaraKube Cloud's own Postgres password onto the package.

**Added**

- `assertNotSent()` on `Bao::fake()`, the counterpart of `assertSent()`.

**Docs**

- The opening example no longer scrolls sideways.
- The docs now live at https://docs.luchtech.dev/laravel-openbao

## v0.1.0 - 2026-12-21

The first release of OpenBao for Laravel, by LuchTech Web Development Services, the team behind LaraKube Cloud.

**Secrets**

- `Bao::get()`, `put()`, `patch()`, `find()`, `list()` and `delete()` on the key-value store, with versions, check-and-set and metadata on `Bao::kv()`.
- `bao://` references in `.env` and config, resolved at boot and never written to the config cache.
- `bao:env:push` and `bao:env:pull` move `.env` values into OpenBao and back.

**Database passwords that rotate without downtime**

- Add `'openbao' => ['role' => '...']` to a connection. The app fetches the password, caches it until shortly before the next rotation, and reconnects with fresh credentials if the database refuses the old ones.
- Static and dynamic roles, leases, and `bao:db:rotate`.
- Tested on real Postgres and MySQL, including a rotation the app wasn't told about.

**Encryption**

- The `Encrypted::using('key')` Eloquent cast, using OpenBao transit.
- `bao:transit:encrypt` for existing plain-text rows, and `bao:transit:rewrap` after a key rotation.

**Logging in**

- Token, AppRole, userpass, JWT and Kubernetes.
- Tokens are cached encrypted, and the app logs in again by itself when a token expires or is revoked.

**And**

- `bao:status`, `bao:check` (a deploy gate), `bao:cache:clear`.
- `Bao::fake()` with assertions for your tests.
- Works without Laravel too.

Tested in CI against OpenBao 2.6 and 2.7, on PHP 8.3 to 8.5 and Laravel 12 and 13.

Docs: https://github.com/luchavez-technologies/laravel-openbao/tree/main/docs
