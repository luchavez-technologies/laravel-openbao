<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LuchTech\OpenBao\Laravel\DatabaseCredentialResolver;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use Throwable;

use function Laravel\Prompts\confirm;

class DatabaseRotateCommand extends Command
{
    protected $signature = 'bao:db:rotate
        {connection? : A connection in config/database.php with an \'openbao\' role (default: the default connection)}
        {--force : Rotate without asking}';

    protected $description = "Rotate a database connection's password in OpenBao now, then prove the app reconnects";

    public function handle(OpenBaoManager $manager): int
    {
        $name = $this->argument('connection');
        $default = config('database.default');
        $name = is_string($name) ? $name : (is_string($default) ? $default : 'default');
        $settings = config("database.connections.{$name}.openbao");

        if (! is_array($settings) || ! is_string($settings['role'] ?? null)) {
            $this->components->error("Database connection '{$name}' has no 'openbao' => ['role' => ...] settings, so OpenBao does not manage its password.");

            return self::FAILURE;
        }

        if (($settings['dynamic'] ?? false) === true) {
            $this->components->error("'{$name}' uses a dynamic role: each connection already gets its own short-lived user. There is no password to rotate.");

            return self::FAILURE;
        }

        $role = $settings['role'];
        if (! $this->option('force') && (! $this->input->isInteractive()
            || ! confirm("Rotate the password of OpenBao role '{$role}' now?", hint: 'Every app using this role reconnects with the new password; this package does it by itself.'))) {
            $this->components->warn('Not rotated. Pass --force to rotate without asking.');

            return self::FAILURE;
        }

        $connection = is_string($settings['connection'] ?? null) ? $settings['connection'] : null;
        $mount = is_string($settings['mount'] ?? null) ? $settings['mount'] : 'database';
        $manager->connection($connection)->database($mount)->rotate($role);
        $credentials = (new DatabaseCredentialResolver($manager))->credentials($settings, fresh: true);

        try {
            DB::purge($name);
            DB::connection($name)->getPdo();
        } catch (Throwable $e) {
            $this->components->error("Rotated, but '{$name}' could not connect with the new password: ".$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Rotated '{$role}'. Connection '{$name}' reconnected as {$credentials['username']} with the new password.");

        return self::SUCCESS;
    }
}
