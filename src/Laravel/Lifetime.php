<?php

namespace LuchTech\OpenBao\Laravel;

/**
 * @internal
 */
final class Lifetime
{
    /**
     * How long to keep something OpenBao gave for $ttl seconds: until $refreshBefore seconds
     * before it ends, but never past half its life, and at least 5 seconds.
     */
    public static function cacheFor(int $ttl, int $refreshBefore): int
    {
        return max(5, $ttl - min($refreshBefore, intdiv($ttl, 2)));
    }
}
