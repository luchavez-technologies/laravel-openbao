<?php

namespace LuchTech\OpenBao\Laravel;

use InvalidArgumentException;
use LuchTech\OpenBao\Data\DatabaseCredentials;
use PDOException;
use Throwable;

/**
 * Gives a Laravel database connection its username and password from an OpenBao database role,
 * cached until shortly before the next rotation (static) or the end of the lease (dynamic).
 *
 * @internal
 */
final class DatabaseCredentialResolver
{
    public function __construct(private readonly OpenBaoManager $bao) {}

    /**
     * @param  array<array-key, mixed>  $settings  the connection's 'openbao' array
     * @return array{username: string, password: string}
     */
    public function credentials(array $settings, bool $fresh = false): array
    {
        $role = is_string($settings['role'] ?? null) && $settings['role'] !== ''
            ? $settings['role']
            : throw new InvalidArgumentException("A database connection's 'openbao' settings need a 'role'.");
        $mount = is_string($settings['mount'] ?? null) ? $settings['mount'] : 'database';
        $connection = is_string($settings['connection'] ?? null) ? $settings['connection'] : null;
        $dynamic = ($settings['dynamic'] ?? false) === true;

        $key = implode('|', [$connection ?? $this->bao->defaultConnection(), $mount, $role, $dynamic ? 'dynamic' : 'static']);
        $cache = $this->bao->encryptedCache('database');

        if (! $fresh) {
            $cached = $cache->get($key);
            if (is_string($cached['username'] ?? null) && is_string($cached['password'] ?? null)) {
                return ['username' => $cached['username'], 'password' => $cached['password']];
            }
        }

        $database = $this->bao->connection($connection)->database($mount);
        $credentials = $dynamic ? $database->credentials($role) : $database->staticCredentials($role);

        $cache->put($key, ['username' => $credentials->username, 'password' => $credentials->password()], $this->cacheFor($credentials));

        return ['username' => $credentials->username, 'password' => $credentials->password()];
    }

    /**
     * Whether connecting failed because the database refused the username or password.
     */
    public static function isAuthenticationFailure(Throwable $e): bool
    {
        if (! $e instanceof PDOException) {
            return false;
        }

        return preg_match('/28P01|SQLSTATE\[28000\]|\[1045\]|password authentication failed|Access denied for user|Login failed for user/i', $e->getMessage()) === 1;
    }

    private function cacheFor(DatabaseCredentials $credentials): int
    {
        return $credentials->ttl > 0 ? Lifetime::cacheFor($credentials->ttl, $this->bao->refreshBefore()) : 300;
    }
}
