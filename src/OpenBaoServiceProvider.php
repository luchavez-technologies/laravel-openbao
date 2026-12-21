<?php

namespace LuchTech\OpenBao;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;
use LuchTech\OpenBao\Laravel\ConfigResolver;
use LuchTech\OpenBao\Laravel\DatabaseCredentialResolver;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use PDO;
use PDOException;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class OpenBaoServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-openbao')
            ->hasConfigFile('openbao')
            ->hasCommands([
                Commands\StatusCommand::class,
                Commands\CheckCommand::class,
                Commands\EnvPushCommand::class,
                Commands\EnvPullCommand::class,
                Commands\DatabaseRotateCommand::class,
                Commands\TransitEncryptCommand::class,
                Commands\TransitRewrapCommand::class,
                Commands\CacheClearCommand::class,
            ]);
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

    public function packageBooted(): void
    {
        $config = $this->app->make(Config::class);

        $settings = $config->get('openbao.resolve_config');
        if (is_array($settings) && ($settings['enabled'] ?? false) === true && ! $this->leavesReferences()) {
            (new ConfigResolver($this->app->make(OpenBaoManager::class)))->resolve($config, is_int($settings['ttl'] ?? null) ? $settings['ttl'] : 300);
        }

        $this->callAfterResolving('db', function (DatabaseManager $db) use ($config): void {
            $connections = $config->get('database.connections');
            foreach (is_array($connections) ? $connections : [] as $name => $connection) {
                if (is_array($connection) && is_array($connection['openbao'] ?? null)) {
                    // Settings are read again on each connect: one whose 'openbao' key is gone connects as usual.
                    $db->extend((string) $name, fn (array $settings, string $name): Connection => is_array($settings['openbao'] ?? null)
                        ? $this->databaseConnection($settings, $name)
                        : $this->app->make('db.factory')->make($settings, $name));
                }
            }
        });
    }

    /**
     * A connection that asks OpenBao for its username and password when it connects, and asks
     * again once if the database refuses them (the password was rotated since it was cached).
     *
     * @param  array<array-key, mixed>  $settings
     */
    private function databaseConnection(array $settings, string $name): Connection
    {
        if (isset($settings['read']) || isset($settings['write'])) {
            throw new InvalidArgumentException("Database connection '{$name}' gets its credentials from OpenBao, which does not support read/write connections yet.");
        }

        /** @var array<array-key, mixed> $openbao */
        $openbao = $settings['openbao'];
        /** @var ConnectionFactory $factory */
        $factory = $this->app->make('db.factory');
        $resolver = new DatabaseCredentialResolver($this->app->make(OpenBaoManager::class));

        $connect = function (bool $fresh) use ($factory, $resolver, $settings, $openbao): PDO {
            $config = array_merge($settings, $resolver->credentials($openbao, $fresh));

            return $factory->createConnector($config)->connect($config);
        };

        return $factory->make($settings, $name)->setPdo(function () use ($connect): PDO {
            try {
                return $connect(false);
            } catch (PDOException $e) {
                if (! DatabaseCredentialResolver::isAuthenticationFailure($e)) {
                    throw $e;
                }

                return $connect(true);
            }
        });
    }

    private function leavesReferences(): bool
    {
        $argv = $_SERVER['argv'] ?? [];

        return $this->app->runningInConsole() && is_array($argv) && ConfigResolver::leavesReferences(array_values(array_filter($argv, is_string(...))));
    }
}
