<?php

namespace LuchTech\OpenBao\Laravel;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use LuchTech\OpenBao\Auth\AuthToken;

/**
 * Keeps login tokens between requests, encrypted with the app key, until shortly before they expire.
 *
 * @internal
 */
final class TokenCache
{
    public function __construct(
        private readonly Repository $cache,
        private readonly StringEncrypter $encrypter,
        private readonly string $prefix,
        private readonly int $refreshBefore,
    ) {}

    /**
     * @param  Closure(): AuthToken  $login
     */
    public function remember(string $key, Closure $login): string
    {
        $cached = $this->cache->get($this->key($key));
        if (is_string($cached)) {
            try {
                $token = $this->encrypter->decryptString($cached);
                if ($token !== '') {
                    return $token;
                }
            } catch (DecryptException) {
                // The app key changed: log in again.
            }
        }

        return $this->fresh($key, $login);
    }

    /**
     * @param  Closure(): AuthToken  $login
     */
    public function fresh(string $key, Closure $login): string
    {
        $token = $login();

        // A token that never expires is still re-checked hourly; a short one is kept for at least a few seconds.
        $seconds = $token->ttl === 0 ? 3600 : max(5, $token->ttl - min($this->refreshBefore, intdiv($token->ttl, 2)));
        $this->cache->put($this->key($key), $this->encrypter->encryptString($token->value()), $seconds);

        return $token->value();
    }

    public function forget(string $key): void
    {
        $this->cache->forget($this->key($key));
    }

    private function key(string $key): string
    {
        return $this->prefix.':'.hash('sha256', $key);
    }
}
