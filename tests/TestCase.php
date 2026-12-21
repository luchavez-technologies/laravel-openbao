<?php

namespace LuchTech\OpenBao\Tests;

use LuchTech\OpenBao\OpenBaoServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [
            OpenBaoServiceProvider::class,
        ];
    }
}
