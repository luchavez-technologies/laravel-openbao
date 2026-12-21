---
title: Encrypting data
sidebar_position: 6
---

# Encrypting data with a key you never hold

OpenBao's transit engine encrypts and decrypts for you. The key never leaves OpenBao, so a stolen database dump, or even a stolen `.env`, reveals nothing.

## The Eloquent cast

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

`Encrypted::using('key', 'transit', 'ops')` names another mount and connection.

A value that isn't ciphertext yet is returned as it is, so you can add the cast to a column that already has data. Then encrypt the existing rows:

```bash
php artisan bao:transit:encrypt Customer
```

Each encrypt or decrypt is a request to OpenBao, so use the cast for sensitive fields, not for columns you show hundreds of times on one page. You can't search or sort on an encrypted column.

## Rotating the key

```php
Bao::transit()->rotate('customers');
```

Old ciphertext still decrypts. To move every row to the new key version:

```bash
php artisan bao:transit:rewrap Customer
```

Rewrapping happens inside OpenBao: the plain text never reaches your app.

## In code

```php
$ciphertext = Bao::transit()->encrypt('customers', '123-45-6789');
Bao::transit()->decrypt('customers', $ciphertext);
Bao::transit()->rewrap('customers', $ciphertext);
Bao::transit()->createKey('customers');
Bao::transit()->key('customers')->latestVersion;
Transit::isCiphertext($value);
```
