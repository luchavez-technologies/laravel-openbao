<?php

namespace LuchTech\OpenBao\Laravel;

use Illuminate\Contracts\Config\Repository as Config;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use RuntimeException;

/**
 * Replaces "bao://<mount>/<path>#<key>" strings in config with the key-value secret they point at.
 *
 * @internal
 */
final class ConfigResolver
{
    public const PREFIX = 'bao://';

    public function __construct(private readonly OpenBaoManager $bao) {}

    /**
     * @return int how many values were replaced
     */
    public function resolve(Config $config, int $ttl = 300): int
    {
        $references = [];
        self::collect($config->all(), '', $references);
        if ($references === []) {
            return 0;
        }

        $secrets = [];
        foreach (array_unique($references) as $dotted => $reference) {
            [$mount, $path, $key] = self::parse($reference);
            try {
                $secrets[$mount.'/'.$path] ??= $this->readCached($mount, $path, $ttl);
            } catch (OpenBaoException $e) {
                throw new RuntimeException("Config '{$dotted}' points at {$reference}, which could not be read: {$e->getMessage()}", 0, $e);
            }

            if (! array_key_exists($key, $secrets[$mount.'/'.$path])) {
                throw new RuntimeException("Config '{$dotted}' points at {$reference}, but that secret has no key '{$key}'.");
            }
        }

        foreach ($references as $dotted => $reference) {
            [$mount, $path, $key] = self::parse($reference);
            $config->set($dotted, $secrets[$mount.'/'.$path][$key]);
            $this->bao->rememberResolvedReference($dotted, $reference);
        }

        return count($references);
    }

    /**
     * Every reference still in config, and every one already replaced.
     *
     * @return array<string, string> config key => reference
     */
    public function references(Config $config): array
    {
        $found = [];
        self::collect($config->all(), '', $found);

        return $this->bao->resolvedReferences() + $found;
    }

    /**
     * Read one reference, uncached.
     */
    public function read(string $reference): mixed
    {
        [$mount, $path, $key] = self::parse($reference);
        $secret = $this->bao->kv($mount)->get($path);

        if (! $secret->has($key)) {
            throw new RuntimeException("{$reference}: that secret has no key '{$key}'.");
        }

        return $secret->get($key);
    }

    /**
     * Artisan commands that run with the references left as they are: the ones that write the config
     * cache (it must keep references, not secrets), the ones that repair an app whose OpenBao is out
     * of reach, the one Composer runs, and this package's own, which handle references themselves.
     */
    private const LEAVES_REFERENCES = ['config:cache', 'optimize', 'config:clear', 'optimize:clear', 'package:discover'];

    /**
     * @param  list<string>  $argv
     */
    public static function leavesReferences(array $argv): bool
    {
        $command = array_values(array_filter(array_slice($argv, 1), fn (string $arg): bool => ! str_starts_with($arg, '-')))[0] ?? '';

        return in_array($command, self::LEAVES_REFERENCES, true) || str_starts_with($command, 'bao:');
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    public static function parse(string $reference): array
    {
        if (preg_match('#^bao://([^/\#]+)/([^\#]+)\#(.+)$#', $reference, $m) !== 1) {
            throw new RuntimeException("'{$reference}' is not a valid OpenBao reference. Use bao://<mount>/<path>#<key>, e.g. bao://secret/myapp/stripe#secret.");
        }

        return [$m[1], $m[2], $m[3]];
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string, string>  $found
     */
    private static function collect(array $values, string $prefix, array &$found): void
    {
        foreach ($values as $key => $value) {
            $dotted = $prefix.$key;
            if (is_array($value)) {
                self::collect($value, $dotted.'.', $found);
            } elseif (is_string($value) && str_starts_with($value, self::PREFIX)) {
                $found[$dotted] = $value;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readCached(string $mount, string $path, int $ttl): array
    {
        $cache = $this->bao->encryptedCache('config');
        $key = $this->bao->defaultConnection().'|'.$mount.'/'.$path;

        $values = $ttl > 0 ? $cache->get($key) : null;
        if ($values === null) {
            $values = $this->bao->kv($mount)->get($path)->all();
            if ($ttl > 0) {
                $cache->put($key, $values, $ttl);
            }
        }

        return $values;
    }
}
