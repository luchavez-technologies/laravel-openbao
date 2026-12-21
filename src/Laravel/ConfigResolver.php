<?php

namespace LuchTech\OpenBao\Laravel;

use Illuminate\Contracts\Config\Repository as Config;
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
        $this->collect($config->all(), '', $references);
        if ($references === []) {
            return 0;
        }

        $secrets = [];
        foreach (array_unique($references) as $dotted => $reference) {
            [$mount, $path, $key] = self::parse($reference);
            $secrets[$mount.'/'.$path] ??= $this->read($mount, $path, $ttl);

            if (! array_key_exists($key, $secrets[$mount.'/'.$path])) {
                throw new RuntimeException("Config '{$dotted}' points at {$reference}, but that secret has no key '{$key}'.");
            }
        }

        foreach ($references as $dotted => $reference) {
            [$mount, $path, $key] = self::parse($reference);
            $config->set($dotted, $secrets[$mount.'/'.$path][$key]);
        }

        return count($references);
    }

    /**
     * Whether this process is writing the config cache: then references must stay as they are.
     *
     * @param  list<string>  $argv
     */
    public static function isCachingConfig(array $argv): bool
    {
        return array_intersect($argv, ['config:cache', 'optimize']) !== [];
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
    private function collect(array $values, string $prefix, array &$found): void
    {
        foreach ($values as $key => $value) {
            $dotted = $prefix.$key;
            if (is_array($value)) {
                $this->collect($value, $dotted.'.', $found);
            } elseif (is_string($value) && str_starts_with($value, self::PREFIX)) {
                $found[$dotted] = $value;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $mount, string $path, int $ttl): array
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
