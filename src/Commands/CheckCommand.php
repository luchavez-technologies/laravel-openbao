<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use LuchTech\OpenBao\Laravel\ConfigResolver;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use Throwable;

use function Laravel\Prompts\table;

class CheckCommand extends Command
{
    protected $signature = 'bao:check';

    protected $description = 'Check every bao:// reference in config resolves and every OpenBao database connection connects (fails for a deploy gate)';

    public function handle(OpenBaoManager $manager): int
    {
        $rows = [];
        $failed = 0;
        $check = function (string $what, callable $test) use (&$rows, &$failed): void {
            try {
                $test();
                $rows[] = ['<fg=green>✓</>', $what, ''];
            } catch (Throwable $e) {
                $failed++;
                $rows[] = ['<fg=red>✗</>', $what, $e->getMessage()];
            }
        };

        $check('OpenBao login ('.$manager->defaultConnection().')', fn () => $manager->connection()->token()->lookup());

        $resolver = new ConfigResolver($manager);
        foreach (ConfigResolver::references(config()) as $key => $reference) {
            $check("config('{$key}') ← {$reference}", fn () => $resolver->read($reference));
        }

        $connections = config('database.connections');
        foreach (is_array($connections) ? $connections : [] as $name => $connection) {
            if (is_array($connection) && is_array($connection['openbao'] ?? null)) {
                $check("database connection '{$name}'", function () use ($name): void {
                    DB::purge((string) $name);
                    DB::connection((string) $name)->getPdo();
                });
            }
        }

        if (count($rows) === 1) {
            $this->components->info('No bao:// references in config and no database connection uses OpenBao. Only the login was checked.');
        }

        table(['', 'Check', 'Problem'], $rows);

        if ($failed > 0) {
            $this->components->error("{$failed} check(s) failed.");

            return self::FAILURE;
        }

        $this->components->info('Everything this app needs from OpenBao is reachable.');

        return self::SUCCESS;
    }
}
