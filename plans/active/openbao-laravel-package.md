# OpenBao for Laravel: a public package

A Laravel package for OpenBao (also usable with HashiCorp Vault where the APIs match), published on Packagist as `luchtech/laravel-openbao`. The README and docs credit **LuchTech Web Development Services, the team behind LaraKube Cloud** (linking to https://cloud.larakube.app): always that full name and "LaraKube Cloud", never bare "LaraKube".

> **Why `luchtech/`:** the `larakube` vendor on Packagist belongs to an unrelated project, so it isn't available.

> **Repo:** `luchavez-technologies/laravel-openbao`, published as `luchtech/laravel-openbao`. The LaraKube CLI keeps a pointer at `cli/plans/active/openbao-laravel-package.md`.

## Why

- **The gap is real (checked 2026-12-21):**
  - The packages that name OpenBao have almost no users: `gtelphp/vault` (maintenance unclear) and `deepdigs/laravel-vault-suite` (0 installs).
  - The Vault packages mostly do only key-value reads and writes: `smithingdev/laravel-vault` and `lucasberto/laravel-vault`.
  - No search result showed a package called `laravel-openbao`.
- **Vault's licence change in 2023 drives people to OpenBao,** and they need tools.
- **We have run it for real.** The hard parts aren't key-value reads:
  - database passwords that rotate;
  - logging in from a pod with its Kubernetes ServiceAccount;
  - unsealing;
  - the incident where a rotated password never reached the app.

  The package should make those easy and safe. That is what sets it apart.
- **It dogfoods:** the LaraKube CLI drops its home-made connector (`app/Http/Integrations/OpenBao/`, one connector and two generic "any path" requests) and uses the package.

## What the CLI uses today (the first real feature list)

From `grep` over `cli/app`:

- **`sys/`:**
  - `init`, `unseal`, `seal`, `seal-status`;
  - `mounts`, `auth`, `policies`.
- **Key-value v2:** `secret/data`, `secret/metadata`.
- **Database engine:**
  - `database/config`;
  - `database/static-roles`, `database/static-creds`, `database/rotate-role`.
- **Auth methods:** `kubernetes`, `oidc`, `userpass`.

The CLI reaches OpenBao through `kubectl port-forward`. **The package must not know about Kubernetes transport:** it takes a base URL, and lets the caller supply its own Saloon sender or HTTP client.

## The API we want (sketch, settle in Phase 2)

```php
use LuchTech\OpenBao\Facades\Bao;

// Key-value v2
Bao::kv()->put('myapp/stripe', ['secret' => $value]);
Bao::kv()->get('myapp/stripe')->value('secret');
Bao::kv('other-mount')->version(3)->get('myapp/stripe');
Bao::kv()->list('myapp/');
Bao::kv()->delete('myapp/stripe');           // soft delete; ->destroy() is explicit

// Database engine
Bao::database()->staticRole('app')->credentials();   // username + password
Bao::database()->staticRole('app')->rotate();
Bao::database()->role('readonly')->credentials();    // short-lived, with a lease

// Transit: encrypt without storing
Bao::transit('payments')->encrypt($plain);
Bao::transit('payments')->decrypt($cipher);

// Several servers, like database connections
Bao::connection('ops')->sys()->sealStatus();

// Tests
Bao::fake(['kv' => ['myapp/stripe' => ['secret' => 'test']]]);
Bao::assertRead('myapp/stripe');
```

**Errors are typed, never a raw HTTP failure:**
- `SealedException`;
- `PermissionDeniedException` (names the path and the policy problem);
- `NotFoundException`;
- `ConnectionException`.

**Secret values never appear in an exception message, a log line or `dd()` output.** Responses hold values behind accessors and redact themselves when dumped.

## Phases

### Phase 0: check before building (no code)

- **Names:** the `luchtech` vendor had no packages on Packagist on 2026-12-21; confirm again before publishing. Is `luchavez-technologies/laravel-openbao` free on GitHub? (The org that holds `larakube-app-schema` and the other repos.)
- **Versions** (check the real latest; never pin from memory):
  - **OpenBao:** the latest found was 2.7.2 (2026-10-26); confirm on the GitHub releases page.
  - **Saloon:** 4.5.3 (2026-12-02) per `composer show --latest`; the CLI is on 4.0.0. Check that `saloonphp/laravel-plugin` supports 4.x.
  - **Laravel:** 12 and 13, which means PHP `^8.3`.
- **OpenBao features to confirm in its current docs:**
  - namespaces (and in which version they arrived);
  - whether the KV v2, transit, database and Kubernetes-auth APIs match Vault's.

  Only claim Vault compatibility for what we test.
- **Licence:** plain MIT, not the FSL-1.1-MIT that `app-schema` uses. FSL isn't open source until it converts to MIT after two years, many companies won't adopt it, and community credit needs a real open-source licence. OpenBao is MPL-2.0; an API client is unaffected, but confirm.

**STOP:** names and versions go into Progress.

### Phase 1: the core client (works without Laravel)

- **Done:** scaffold the repo the way `app-schema` was made: `gh repo create luchavez-technologies/laravel-openbao --template spatie/package-skeleton-laravel --public --clone`, then `php ./configure.php`.
  - Answers: vendor `luchtech`, package `laravel-openbao`, namespace `LuchTech\OpenBao`, author LuchTech Web Development Services. Keep PHPStan, Pint, Dependabot and the changelog updater.
  - Then set the licence to MIT and drop the template's migration and view stubs.
- **This gives us:**
  - `spatie/laravel-package-tools` and Testbench with a workbench app;
  - Pest, Larastan, Pint;
  - the four GitHub workflows `app-schema` has.

  Add the OpenBao dev-server service to `run-tests.yml`.
- **Register the repo in `repos.json` and `larakube-workspace`:** James does this.

- **Saloon connector and requests, plus token auth.** Settings: base URL, token, namespace, timeout, TLS CA.
- **Coverage:**
  - key-value v2: get, put, patch, list, delete, destroy, versions, metadata;
  - `sys`: health and seal status.
- **The typed errors and the redaction rule above.**
- **Tests:**
  - unit tests with Saloon's `MockClient`;
  - **integration tests against a real OpenBao dev server in GitHub Actions** (a Docker service). Real-server CI is the credibility point: say so in the README.

### Phase 2: the Laravel layer

- **The usual Laravel pieces:** service provider, `Bao` facade, `config/openbao.php` with named connections, and a `bao()` helper.
- **Ways to log in:**
  - token;
  - AppRole;
  - **Kubernetes** (reads the pod's ServiceAccount token from its standard path);
  - userpass;
  - JWT/OIDC.

  Login tokens are cached in a chosen cache store and renewed before they expire.
- **`Bao::fake()`** with assertions, like `Http::fake()`.
- **Docs:** README with copy-paste examples for each login method.

### Phase 3: the engines people actually struggle with

- **Database:**
  - static roles: read credentials, rotate, read rotation info;
  - dynamic roles with leases: renew and revoke.
- **Transit:** encrypt, decrypt, rewrap, datakey. An **Eloquent cast** (`TransitEncrypted::class`) stores ciphertext and decrypts on read.
- **Admin calls** (what the LaraKube CLI uses):
  - init and unseal;
  - mounts, auth methods, policies;
  - database config and role creation.

  Keep these under `Bao::sys()` and `Bao::admin()` so app code doesn't touch them by accident.

### Phase 4: the feature nobody else has: rotation-safe database passwords

- **A database connection whose password comes from a static role:**

  ```php
  'password' => bao('database/static-creds/app#password')
  ```

- **On an authentication failure, it fetches fresh credentials once and reconnects,** instead of failing until someone restarts the app. This is the exact failure LaraKube hit in production when a rotated password wasn't re-synced.
- **Optional loading at boot:** `bao://` references in config are resolved when the app starts.
  - Document that `config:cache` would write the values to disk.
  - Refuse to cache them, or warn, as decided in this phase.

### Phase 5: release and dogfood

- **Docs site or a thorough README, changelog, `v0.1.0` tag, Packagist.**
- **LaraKube Cloud uses it first:** its own OpenBao client is swapped for the package on Cloud's `feat/laravel-openbao` branch. Plan: `cloud/plans/active/cloud-uses-laravel-openbao.md`.
- **Switch the LaraKube CLI** from its own connector to the package, through the custom sender (port-forward).
  - The full CLI suite must pass.
  - Run `secrets:*` once on `kiri` after `./build`.
- **Then announce:** Laravel News, r/laravel, the OpenBao community/discussions, and a LaraKube video. The real-server CI and the rotation story are the hook.

## Decisions for James

1. **Vendor and name:** `luchtech/laravel-openbao` with namespace `LuchTech\OpenBao` (recommended), decided.
2. **Repo:** `luchavez-technologies/laravel-openbao` (recommended), public from day one?
3. **Vault claim:** "OpenBao first; works with Vault for the features we test against Vault" (recommended), or OpenBao only?
4. **Should the CLI adopt the package** at `v0.1.0`, or wait for `v1.0`? Recommended: at `v0.1.0`. Dogfooding is how we find the rough edges.

## Progress

- [ ] Phase 0: mostly done (2026-12-21); one item left
  - **Names:**
    - `luchtech` has no packages on Packagist, and no Packagist user has that name. **James submits the repo on packagist.org** to claim the vendor: Packagist gives a vendor to the first package published under it.
    - GitHub `luchtech` is James's own account. The repo is `luchavez-technologies/laravel-openbao`.
  - **OpenBao:** latest stable is **v2.7.4 (2026-12-17)**, from the GitHub releases API (a web search had said 2.7.2). The 2.6 line still gets fixes (v2.6.6, 2026-11-19). Namespaces exist and are actively fixed in 2.7.x; the version that introduced them wasn't checked. CI's dev server pins `2.7.4` and moves deliberately.
  - **Saloon:** v4.5.3 (2026-12-02). `saloonphp/laravel-plugin` is now **v5.0.2**: it needs Saloon `^4.0` and Laravel `^12.39 || ^13.0`. **Decision:** the package depends on `saloonphp/saloon` only, not the plugin, so apps aren't forced onto a plugin version. The LaraKube CLI still pins plugin `^4.0`, a separate upgrade for the CLI.
  - **Laravel / PHP:** Laravel 12 and 13, PHP 8.3 to 8.5. CI runs that matrix on Ubuntu and Windows, and it passed on the first push.
  - **Left:** which KV v2, transit, database and Kubernetes-auth endpoints match Vault. Settle it during Phase 1 by testing against both, before the README claims anything.
- [x] Scaffold (from Phase 1), done ahead because James approved creating the repo:
  - created from `spatie/package-skeleton-laravel`; `configure.php` run unattended (Ray off);
  - removed the migration, model factory, views and sample command;
  - PHP `^8.3`, Laravel 12 and 13 (Laravel 11 no longer gets security fixes);
  - PHPStan at `max`; MIT licence in the company's name; no `FUNDING.yml` until Sponsors is set up;
  - template tests and PHPStan pass.
- [x] Phase 1: the core client (2026-12-21)
  - **Built:**
    - `OpenBao::make()`; `OpenBaoConnector` (Saloon `^4.5`, token wrapped in `SensitiveParameterValue`, `X-Vault-Token` and `X-Vault-Namespace` headers, timeouts, TLS `verify`);
    - `kv($mount)`: `get`, `find`, `put` (with check-and-set), `patch`, `list`, `delete`, `undelete`, `destroy`, `metadata`, `purge`;
    - `sys()`: `health` (never throws for sealed, uninitialised or standby), `sealStatus`.
  - **Typed exceptions:** they hold only the method, the path, the status and OpenBao's errors, never the request or the response.
  - **Paths:** each path segment is URL-encoded; `.` and `..` are refused.
  - **`Secret` redacts its values** in `print_r`, `var_dump`, `var_export`, Symfony `dump()` and `json_encode`, and throws on `serialize()`.
  - **Checked against a real 2.7.4 server, not from memory:**
    - PATCH needs `application/merge-patch+json` (415 otherwise);
    - listing is `GET …?list=true`, and an empty path is 404 with `{"errors":[]}`;
    - a sealed server answers 503 `"Vault is sealed"`;
    - an empty JSON body must be `{}`: OpenBao rejects `[]` with 400, which is what Laravel's HTTP client sends.
  - **Tests:**
    - 31 unit tests (Saloon `MockClient`), including redaction;
    - arch rules: the client uses no `Illuminate`, every exception extends `OpenBaoException`, requests stay internal;
    - 8 integration tests on OpenBao 2.7.4 and 2.6.6: the full key-value lifecycle, check-and-set, 404, 403, unreachable, namespaces.
  - **Still open:** testing against HashiCorp Vault before the README claims Vault support. Namespaces are Vault Enterprise-only, so those tests would skip there.
- [x] Phase 2: the Laravel layer (2026-12-21)
  - **Laravel pieces:**
    - `config/openbao.php` with named connections; `OpenBaoManager` (singleton) behind the `Bao` facade; `OpenBao` resolvable from the container.
    - Login methods (`src/Auth`, no Laravel): token, AppRole, userpass, JWT, Kubernetes. Kubernetes and JWT read their token file again at every login, because platforms rotate it.
    - A failed login throws `AuthenticationException` (OpenBao answers 400, e.g. "invalid role or secret ID").
  - **Token caching:**
    - tokens are cached in a configurable store, encrypted with the app key, until `refresh_before` seconds before they expire;
    - on a 403 the client logs in once more and retries (`refreshTokenUsing`), and a second 403 is thrown;
    - the cache and encrypter load only for logins, so a plain token works without an app key.
  - **`Bao::fake()`:** an in-memory key-value store with versions, patch, check-and-set, list, soft delete, metadata and purge. It has `respond()` for any other request, and `assertRead`, `assertWritten`, `assertNotWritten`, `assertNothingWritten`, `assertDeleted`, `assertSent` and `assertNothingSent`.
  - **Bugs the tests caught:**
    - Saloon builds a connector's headers once and clones share that store, so `withToken()` kept sending the old token after a refresh. It's now reset.
    - The fake returned objects where real JSON gives arrays.
  - **Tests:**
    - 49 unit and Laravel tests;
    - 11 integration tests on 2.7.4 and 2.6.6, including AppRole and userpass logins from config, logging in again after a real `revoke-self`, and wrong credentials.
- [x] Phase 3: database, transit, leases (2026-12-21)
  - **What's built:**
    - `Bao::database()`: `staticCredentials()`, `credentials()` (dynamic, with a lease) and `rotate()`. `DatabaseCredentials` redacts the password in dumps and refuses to serialize.
    - `Bao::transit()`: `encrypt` (binary-safe, optional derived-key context), `decrypt`, `rewrap`, `createKey`, `rotate`, `key`, `isCiphertext`.
    - `Bao::sys()`: `renewLease` and `revokeLease`.
    - **Eloquent cast** `LuchTech\OpenBao\Casts\Encrypted` (`Encrypted::using('payments')`): the row holds only `vault:v…`, and a value that isn't ciphertext yet reads as it is, so a column can be encrypted gradually.
    - **Fake:** transit gives reversible fake ciphertext tied to its key and version; `withDatabaseRole()` covers static and dynamic roles; leases work too.
  - **Tests:**
    - integration on 2.7.4 and 2.6.6 against a real Postgres 19, covering static read and rotate, a dynamic lease with renew and revoke, and the transit round trip with rotate and rewrap;
    - CI now starts Postgres beside OpenBao on one Docker network.
  - **Deferred:**
    - transit `datakey` and batch calls, until someone asks;
    - admin calls (mounts, auth methods, policies, database config, init/unseal), until Phase 5, when switching the LaraKube CLI shows exactly which ones it needs. Real setup is mostly done by operators, and app code shouldn't hold those powers.
- [x] Phase 4: rotation-safe database passwords and `bao://` config (2026-12-21)
  - **Database connection:**
    - a connection with an `'openbao' => ['role' => ...]` key gets its username and password from the role when it connects (`DB::extend` per connection, with a lazy PDO resolver), static or `'dynamic' => true`;
    - the credentials are cached, encrypted, until `refresh_before` seconds before the next rotation (the static role's `ttl`) or the end of the lease;
    - when the database refuses them (Postgres 28P01, MySQL 1045, SQL Server "Login failed"), it fetches fresh credentials once and reconnects.
    - **Proof:** an integration test on real Postgres rotates the password behind the app's back, then reconnects. With the retry removed, the same test fails with "password authentication failed for user", the exact incident LaraKube hit in production.
    - **Not supported yet:** read/write split connections (refused with a clear message). `schema:dump` won't see the credentials, because the config holds none.
  - **`bao://` config:**
    - opt-in (`OPENBAO_RESOLVE_CONFIG`); `bao://<mount>/<path>#<key>`, each secret read once and cached encrypted for `ttl` seconds;
    - a missing key names the config key;
    - **Decided:** under `config:cache` and `optimize`, the references are left as they are, so the cache file holds no secret and they're resolved at runtime. No warning needed.
  - **Shared code:** login tokens and credentials now share one encrypted cache (`config/openbao.php` `cache`, which replaces `token_cache`; not released yet, so nothing breaks).
  - **Tests:** 67 unit and Laravel tests; 15 integration tests on 2.7.4 and 2.6.6.
- [x] Artisan commands (2026-12-21, James's idea)
  - **Commands:** `bao:status`, `bao:check` (deploy gate), `bao:env:push`/`bao:env:pull` (move `.env` values to OpenBao and back), `bao:db:rotate`, `bao:transit:encrypt`/`bao:transit:rewrap`, `bao:cache:clear`.
  - **`.env` editing (`Support\EnvFile`):**
    - our own, because `Env::writeVariables` is missing in early Laravel 12 and can't round-trip quoted values;
    - it reads through phpdotenv, so values come out exactly as Laravel sees them;
    - it changes only the target line, and refuses values that span several lines.
  - **Refusals:**
    - `bao:env:push` refuses `APP_KEY`, `APP_PREVIOUS_KEYS` and `OPENBAO_*` (needed to reach OpenBao and to decrypt the cache);
    - it refuses to leave references unless `resolve_config` is on (`--keep` only copies).
  - **Cache:** it gets a generation counter so `bao:cache:clear` can drop everything under hashed keys.
  - **Kubernetes question (James):** the package doesn't need Kubernetes or Stakater Reloader. It reads OpenBao at runtime, so no copied Secret goes stale. LaraKube clusters keep Reloader for apps and tools that read env vars.
- [x] Docs live in the package (2026-12-21, decided with James)
  - **Format:** `docs/*.md` in this repo, with Docusaurus front matter (`title`, `sidebar_position`). There are 10 pages, from Introduction to Safety. A pull request that changes a feature updates its docs in the same commit.
  - **One docs site for all LuchTech packages (the Spatie way):**
    - the site's build script clones each package at its latest tag, and at the last tag of each older major, and copies `docs/` in;
    - each package is its own Docusaurus docs section, so each gets its own version dropdown;
    - a package release pings the site to rebuild (a deploy hook or a repository dispatch).
  - **Chosen over Starlight**, whose community versioning plugin versions the whole site at once, not per package.
  - **Not built yet:** the site itself. Its repo, domain and hosting are James's call. `/docs` is export-ignored, so installs don't ship it.
- [ ] Phase 5
  - [x] `v0.1.0` tagged and on Packagist, after an end-to-end run on a fresh Laravel 13 app (JWT login, Postgres and MySQL rotation, transit, the `.env` commands) that found and fixed three bugs.
  - [x] LaraKube Cloud's vault swapped onto the package (branch, full suite green). Not yet run on cloud.test or staging.
  - [ ] Switch the LaraKube CLI.
  - [ ] Announce.

### CI/CD (2026-12-21)

Spatie's current setup, checked against `spatie/laravel-permission`, `laravel-backup` and `laravel-data`, plus three additions for a package that handles secrets.

- **From Spatie:**
  - `run-tests`: Ubuntu and Windows, PHP 8.3 to 8.5, Laravel 12 and 13, lowest and stable dependencies.
  - `PHPStan`: at `max`, now also on pull requests, as Spatie's does.
  - `Fix PHP code style issues`: Pint commits fixes.
  - `Update Changelog`: on a published release.
  - Dependabot for Actions, plus `dependabot-auto-merge` for minor and patch updates. Its repo check was wrong (`luchtech/…`), so it would never have run; fixed.
- **Added:**
  - **`integration`:** a real OpenBao dev server, 2.7.4 and 2.6.6, on every push and PR, and weekly so a new OpenBao release that breaks us shows up first. Tests live in `tests/Integration` (group `integration`) and skip unless `OPENBAO_ADDR` is set.
  - **`composer-audit`:** daily, and on `composer.json` changes.
  - **`.github/SECURITY.md`:** the issue template already linked to it.
- **Finding:** OpenBao 2.7.4 **rejects `X-Bao-Token` (403) and accepts only `X-Vault-Token`**. A test pins this, so the client must send `X-Vault-Token`.
- **Releasing:**
  1. Tag `vX.Y.Z` on `main`.
  2. Publish a GitHub release with notes. That writes `CHANGELOG.md`, and Packagist picks up the tag through its webhook.
  3. Before `v1.0.0`, breaking changes bump the minor version.
- **Repo settings for James to switch on:**
  - the Packagist GitHub webhook (the "not auto-updated" banner);
  - "Allow auto-merge" (Dependabot auto-merge needs it);
  - private vulnerability reporting;
  - Discussions (the issue template links to it);
  - topics and a homepage.
