---
title: Testing your app
sidebar_position: 10
---

# Testing your app

`Bao::fake()` swaps in an in-memory OpenBao that behaves like the real one: versions, check-and-set, deletes, transit, database roles and leases. No server needed.

```php
use LuchTech\OpenBao\Facades\Bao;

it('stores the Shopify token when a team connects', function () {
    $bao = Bao::fake();

    $this->post('/integrations/shopify', ['access_token' => 'shpat_123', 'shop' => 'acme']);

    $bao->assertWritten('teams/1/shopify', fn (array $values) => $values['access_token'] === 'shpat_123');
});
```

## Seeding

```php
Bao::fake(['secret' => ['shop/stripe' => ['secret' => 'sk_test_123']]]);

Bao::fake()
    ->withDatabaseRole('my-shop', 'shop_user', 'first-password')
    ->withDatabaseRole('reporting', 'report', dynamic: true);
```

Transit works out of the box: the fake's ciphertext decrypts only with the same key.

## Assertions

```php
$bao->assertRead('shop/stripe');
$bao->assertWritten('shop/stripe');
$bao->assertWritten('shop/stripe', fn (array $values) => $values['secret'] === 'sk_new');
$bao->assertNotWritten('shop/stripe');
$bao->assertNothingWritten();
$bao->assertDeleted('teams/1/shopify');
$bao->assertSent(Encrypt::class, fn (Encrypt $request) => $request->key === 'customers');
$bao->assertNotSent(Encrypt::class);
$bao->assertNothingSent();
```

Each takes a `mount:` argument when it isn't `secret`.

## Calls made with `request()`

```php
$bao = Bao::fake()->respondTo('GET', 'sys/policies/acl/app', ['data' => ['policy' => '...']]);

// ... code under test calls Bao::request() ...

$bao->assertRequested('POST', 'sys/mounts/team', fn (?array $body) => $body['type'] === 'kv');
```

Without an answer from `respondTo()`, `request()` gets `[]`.

## Anything the fake doesn't cover

```php
Bao::fake()->respond(SealStatus::class, ['sealed' => true, 't' => 3, 'n' => 5]);
```
