<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use LuchTech\OpenBao\Laravel\ConfigResolver;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use LuchTech\OpenBao\Support\EnvFile;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\table;

class EnvPullCommand extends Command
{
    protected $signature = 'bao:env:pull
        {keys?* : Only these variables (default: every bao:// reference in the file)}
        {--file= : The environment file (default: the app\'s .env)}
        {--force : Write the values without asking}';

    protected $description = 'Put the values of bao:// references back into .env (the reverse of bao:env:push)';

    public function handle(OpenBaoManager $manager): int
    {
        $option = $this->option('file');
        $file = new EnvFile(is_string($option) && $option !== '' ? $option : $this->laravel->environmentFilePath());

        $only = $this->argument('keys');
        $references = array_filter(
            $file->values(),
            fn (string $value, string $key): bool => str_starts_with($value, ConfigResolver::PREFIX) && ($only === [] || in_array($key, $only, true)),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($references === []) {
            $this->components->info('No bao:// references to pull'.($only === [] ? '.' : ' among '.implode(', ', $only).'.'));

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($references as $key => $reference) {
            $rows[] = [$key, $reference];
        }
        table(['Variable', 'From'], $rows);

        if (! $this->option('force') && (! $this->input->isInteractive()
            || ! confirm('Write these secrets into '.basename($file->path).' as plain text?', default: false))) {
            $this->components->warn('Nothing written. Pass --force to write without asking.');

            return self::FAILURE;
        }

        $resolver = new ConfigResolver($manager);
        foreach ($references as $key => $reference) {
            $value = $resolver->read($reference);
            $file->set($key, is_scalar($value) ? (string) $value : (string) json_encode($value));
        }
        $file->save();

        $this->components->info(count($references).' value(s) written back. The secrets stay in OpenBao too.');

        return self::SUCCESS;
    }
}
