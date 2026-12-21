---
title: Storing secrets
sidebar_position: 3
---

# Storing secrets

`Bao::get()`, `put()`, `patch()`, `find()`, `list()` and `delete()` read and write OpenBao's key-value store (version 2), at the `secret/` mount unless you set `OPENBAO_KV_MOUNT`. Every write keeps the previous version. The calls without a shortcut (`metadata()`, `undelete()`, `destroy()`, `purge()`) are on `Bao::kv()`.

## Your customers' API tokens

The token a customer pasted when they connected their Shopify store, or the OAuth token from "Connect your Google account", doesn't belong in a database column:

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

## Reading

```php
$secret = Bao::get('shop/stripe');      // throws NotFoundException if nothing is there
$secret->get('secret');
$secret->has('webhook');
$secret->keys();                              // ['secret', 'webhook']
$secret->version->version;                    // 3

Bao::find('shop/missing');              // null instead of an exception
Bao::get('shop/stripe', version: 2);    // an older version
Bao::list('teams');                     // ['1/', '2/'], [] when empty
Bao::kv()->metadata('shop/stripe');           // every version, when it was made, deleted or destroyed
```

## Writing

```php
Bao::put('shop/stripe', ['secret' => $key, 'webhook' => $hook]);   // exactly these values
Bao::patch('shop/stripe', ['webhook' => $newHook]);                  // keeps the other keys
Bao::put('shop/stripe', $values, cas: 3);                            // only if version 3 is still the latest
```

`cas` (check-and-set) stops two requests from overwriting each other: the write fails with `InvalidRequestException` if someone else wrote first.

## Deleting

```php
Bao::delete('shop/stripe');                  // the latest version, undoable
Bao::delete('shop/stripe', versions: [1, 2]);
Bao::kv()->undelete('shop/stripe', versions: [2]);
Bao::kv()->destroy('shop/stripe', versions: [1]);  // gone for good
Bao::kv()->purge('shop/stripe');                   // every version and the metadata
```

## Another mount

```php
Bao::kv('team-secrets')->get('...');                  // once
Bao::connection()->usingKvMount('team-secrets');      // a client that uses it by default
```
