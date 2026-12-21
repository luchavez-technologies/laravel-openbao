<?php

namespace LuchTech\OpenBao\Laravel;

use Closure;
use LuchTech\OpenBao\Auth\AuthToken;

/**
 * Keeps login tokens between requests until shortly before they expire.
 *
 * @internal
 */
final class TokenCache
{
    public function __construct(
        private readonly EncryptedCache $cache,
        private readonly int $refreshBefore,
    ) {}

    /**
     * @param  Closure(): AuthToken  $login
     */
    public function remember(string $key, Closure $login): string
    {
        $token = $this->cache->get($key)['token'] ?? null;

        return is_string($token) && $token !== '' ? $token : $this->fresh($key, $login);
    }

    /**
     * @param  Closure(): AuthToken  $login
     */
    public function fresh(string $key, Closure $login): string
    {
        $token = $login();

        // A token that never expires is still re-checked hourly; a short one is kept for at least a few seconds.
        $this->cache->put($key, ['token' => $token->value()], $token->ttl === 0 ? 3600 : Lifetime::cacheFor($token->ttl, $this->refreshBefore));

        return $token->value();
    }

    public function forget(string $key): void
    {
        $this->cache->forget($key);
    }
}
