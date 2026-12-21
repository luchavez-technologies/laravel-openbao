<?php

namespace LuchTech\OpenBao\Facades;

use Illuminate\Support\Facades\Facade;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use LuchTech\OpenBao\Testing\FakeOpenBao;

/**
 * @method static \LuchTech\OpenBao\OpenBao connection(?string $name = null)
 * @method static \LuchTech\OpenBao\Data\Secret get(string $path, ?int $version = null)
 * @method static \LuchTech\OpenBao\Data\Secret|null find(string $path, ?int $version = null)
 * @method static \LuchTech\OpenBao\Data\SecretVersion put(string $path, array<string, mixed> $values, ?int $cas = null)
 * @method static \LuchTech\OpenBao\Data\SecretVersion patch(string $path, array<string, mixed> $values)
 * @method static list<string> list(string $path = '')
 * @method static void delete(string $path, list<int> $versions = [])
 * @method static \LuchTech\OpenBao\Resources\KeyValue kv(?string $mount = null)
 * @method static \LuchTech\OpenBao\Resources\Database database(string $mount = 'database')
 * @method static \LuchTech\OpenBao\Resources\Transit transit(string $mount = 'transit')
 * @method static \LuchTech\OpenBao\Resources\Sys sys()
 * @method static \LuchTech\OpenBao\Resources\Token token()
 * @method static array<array-key, mixed> request(string $method, string $path, ?array<array-key, mixed> $body = null)
 * @method static void purge(?string $name = null)
 *
 * @see OpenBaoManager
 */
class Bao extends Facade
{
    /**
     * Swap OpenBao for an in-memory fake for the rest of the test.
     *
     * @param  array<string, array<string, array<string, mixed>>>  $secrets  ['secret' => ['app/db' => ['password' => 'x']]]
     */
    public static function fake(array $secrets = []): FakeOpenBao
    {
        $manager = static::getFacadeRoot();
        if (! $manager instanceof OpenBaoManager) {
            throw new \LogicException('The Bao facade is not bound to an OpenBaoManager.');
        }

        return $manager->fake($secrets);
    }

    protected static function getFacadeAccessor(): string
    {
        return OpenBaoManager::class;
    }
}
