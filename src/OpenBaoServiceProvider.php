<?php

namespace LuchTech\OpenBao;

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
}
