<?php

namespace LuchTech\OpenBao\Facades;

use Illuminate\Support\Facades\Facade;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use LuchTech\OpenBao\Testing\FakeOpenBao;

/**
 * @method static \LuchTech\OpenBao\OpenBao connection(?string $name = null)
 * @method static \LuchTech\OpenBao\Resources\KeyValue kv(string $mount = 'secret')
 * @method static \LuchTech\OpenBao\Resources\Database database(string $mount = 'database')
 * @method static \LuchTech\OpenBao\Resources\Transit transit(string $mount = 'transit')
 * @method static \LuchTech\OpenBao\Resources\Sys sys()
 * @method static \LuchTech\OpenBao\Resources\Token token()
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
