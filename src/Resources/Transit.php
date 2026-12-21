<?php

namespace LuchTech\OpenBao\Resources;

use LuchTech\OpenBao\Data\TransitKey;
use LuchTech\OpenBao\Http\Requests\Transit\CreateKey;
use LuchTech\OpenBao\Http\Requests\Transit\Decrypt;
use LuchTech\OpenBao\Http\Requests\Transit\Encrypt;
use LuchTech\OpenBao\Http\Requests\Transit\ReadKey;
use LuchTech\OpenBao\Http\Requests\Transit\Rewrap;
use LuchTech\OpenBao\Http\Requests\Transit\RotateKey;
use LuchTech\OpenBao\OpenBao;
use SensitiveParameter;
use UnexpectedValueException;

/**
 * Encryption as a service (`transit/`): OpenBao keeps the key, you keep the ciphertext.
 */
final class Transit
{
    public function __construct(
        private readonly OpenBao $client,
        public readonly string $mount = 'transit',
    ) {}

    /**
     * Encrypt with the key's latest version. Returns `vault:v<version>:...`, safe to store anywhere.
     *
     * With no key of that name, OpenBao creates one (if the policy allows it).
     *
     * @param  string|null  $context  for a key made with derived=true: the same context must be given to decrypt
     */
    public function encrypt(string $key, #[SensitiveParameter] string $plaintext, ?string $context = null): string
    {
        return $this->client->send(new Encrypt($this->mount, $key, $plaintext, $context))->child('data')->string('ciphertext');
    }

    public function decrypt(string $key, string $ciphertext, ?string $context = null): string
    {
        $encoded = $this->client->send(new Decrypt($this->mount, $key, $ciphertext, $context))->child('data')->string('plaintext');
        $plaintext = base64_decode($encoded, true);

        if ($plaintext === false) {
            throw new UnexpectedValueException("OpenBao's transit key '{$key}' returned a plaintext that is not base64.");
        }

        return $plaintext;
    }

    /**
     * Re-encrypt with the key's latest version, without the plaintext ever leaving OpenBao. Use after rotate().
     */
    public function rewrap(string $key, string $ciphertext, ?string $context = null): string
    {
        return $this->client->send(new Rewrap($this->mount, $key, $ciphertext, $context))->child('data')->string('ciphertext');
    }

    /**
     * @param  string  $type  aes256-gcm96 (the default), chacha20-poly1305, rsa-4096, ed25519, ...
     */
    public function createKey(string $key, string $type = 'aes256-gcm96'): void
    {
        $this->client->send(new CreateKey($this->mount, $key, $type));
    }

    /**
     * Add a new key version. Old ciphertext still decrypts; rewrap() moves it to the new version.
     */
    public function rotate(string $key): void
    {
        $this->client->send(new RotateKey($this->mount, $key));
    }

    public function key(string $key): TransitKey
    {
        return TransitKey::fromPayload($key, $this->client->send(new ReadKey($this->mount, $key)));
    }

    /**
     * Whether a stored value looks like transit ciphertext (`vault:v1:...`).
     */
    public static function isCiphertext(mixed $value): bool
    {
        return is_string($value) && preg_match('/^vault:v\d+:/', $value) === 1;
    }
}
