<?php

namespace LuchTech\OpenBao\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \LuchTech\OpenBao\OpenBao
 */
class OpenBao extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \LuchTech\OpenBao\OpenBao::class;
    }
}
