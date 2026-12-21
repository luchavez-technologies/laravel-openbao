<?php

namespace LuchTech\OpenBao\Laravel;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use JsonException;
use SensitiveParameter;

/**
 * A cache whose values are encrypted with the app key, under hashed keys: a dump of the
 * cache store shows neither the secrets nor where they came from.
 *
 * @internal
 */
final class EncryptedCache
{
    public function __construct(
        private readonly Repository $cache,
        private readonly StringEncrypter $encrypter,
        private readonly string $prefix,
    ) {}

    /**
     * @return array<string, mixed>|null null when missing, or unreadable (the app key changed)
     */
    public function get(string $key): ?array
    {
        $cached = $this->cache->get($this->key($key));
        if (! is_string($cached)) {
            return null;
        }

        try {
            $value = json_decode($this->encrypter->decryptString($cached), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($value)) {
            return null;
        }

        $map = [];
        foreach ($value as $k => $v) {
            $map[(string) $k] = $v;
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public function put(string $key, #[SensitiveParameter] array $value, int $seconds): void
    {
        $this->cache->put($this->key($key), $this->encrypter->encryptString(json_encode($value, JSON_THROW_ON_ERROR)), max(1, $seconds));
    }

    public function forget(string $key): void
    {
        $this->cache->forget($this->key($key));
    }

    /**
     * Make every entry under this prefix unreachable at once (each expires on its own later).
     */
    public function flush(): void
    {
        $this->cache->forever($this->prefix.':generation', $this->generation() + 1);
    }

    private function generation(): int
    {
        $generation = $this->cache->get($this->prefix.':generation', 0);

        return is_int($generation) ? $generation : 0;
    }

    private function key(string $key): string
    {
        return $this->prefix.':'.$this->generation().':'.hash('sha256', $key);
    }
}
