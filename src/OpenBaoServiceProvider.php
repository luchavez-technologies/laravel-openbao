<?php

namespace LuchTech\OpenBao;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Foundation\Application;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class OpenBaoServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-openbao')
            ->hasConfigFile('openbao');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(OpenBaoManager::class, fn (Application $app): OpenBaoManager => new OpenBaoManager(
            $app->make(Config::class),
            fn (): CacheFactory => $app->make(CacheFactory::class),
            fn (): StringEncrypter => $app->make(StringEncrypter::class),
        ));

        $this->app->bind(OpenBao::class, fn (Application $app): OpenBao => $app->make(OpenBaoManager::class)->connection());
    }
}
