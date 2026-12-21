---
title: Introduction
sidebar_position: 1
slug: /
---

# OpenBao for Laravel

A fluent Laravel client for [OpenBao](https://openbao.org). Read secrets with a facade. Give your database a password that rotates itself without taking the app down. Encrypt customer data with a key your server never sees. Test all of it with `Bao::fake()`.

```php
// A secret, not an .env line
Bao::get('shop/stripe')->get('secret');

// A database password that rotates itself (config/database.php)
'openbao' => ['role' => 'app'],

// A column only OpenBao can read (a model's casts)
'tax_id' => Encrypted::using('customers'),
```

## Why OpenBao, and not the database or `.env`?

Most Laravel apps keep secrets in two places: `.env`, and a column such as `users.stripe_token` or `teams.shopify_access_token`. Both work until the day something leaks.

| | In `.env` or a database column | In OpenBao |
| --- | --- | --- |
| **A leaked database dump or backup** | Every customer's tokens leak with it. Laravel's `encrypted` cast helps only while `APP_KEY` stays secret, and `APP_KEY` sits in the `.env` on the same server. | The dump holds `vault:v1:…` ciphertext and paths. The key never leaves OpenBao. |
| **Who can read it** | Anyone who can read the table, or the file. | Per-app policies: the web app reads `shop/*`, the reporting job reads nothing secret. |
| **Who read it, and when** | No record. | Every read and write in OpenBao's audit log. |
| **Rotating a password** | Edit `.env`, redeploy, hope nothing cached the old one. | OpenBao rotates it on a schedule, and this package reconnects by itself. |
| **A staging copy of production** | Copies the secrets too. | Staging logs in with its own role and sees only staging paths. |

[OpenBao](https://openbao.org) is the open-source community fork of HashiCorp Vault, created after Vault moved to the Business Source License. It is MPL-2.0, hosted by the Linux Foundation's [OpenSSF](https://openssf.org), and free to self-host: there is no paid edition.

## Requirements

- PHP 8.3 or newer
- Laravel 12 or 13
- OpenBao 2.6 or 2.7 (tested against both on every change)

Built by [LuchTech Web Development Services](https://github.com/luchavez-technologies), the team behind [LaraKube Cloud](https://cloud.larakube.app).
