<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use LuchTech\OpenBao\Support\EnvFile;

use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\table;
use function Laravel\Prompts\text;

class EnvPushCommand extends Command
{
    use ReadsInput;

    protected $signature = 'bao:env:push
        {keys?* : The .env variables to move, e.g. STRIPE_SECRET MAIL_PASSWORD}
        {--path= : Where to keep them in OpenBao (default: <app-name>/<environment>)}
        {--mount=secret : The key-value mount}
        {--file= : The environment file (default: the app\'s .env)}
        {--keep : Copy to OpenBao but leave the .env file as it is}';

    protected $description = 'Move .env values into OpenBao, leaving bao:// references in their place';

    /**
     * Keys that can't live in OpenBao: the app needs them to reach OpenBao, or to read its own cache.
     */
    private const STAY_IN_ENV = ['APP_KEY', 'APP_PREVIOUS_KEYS'];

    public function handle(OpenBaoManager $manager): int
    {
        $file = $this->envFile();
        $values = $file->values();
        $keys = $this->keys($values, $file);
        if ($keys === null) {
            return self::FAILURE;
        }

        if (! $this->option('keep') && config('openbao.resolve_config.enabled') !== true) {
            $this->components->error('The app would read the bao:// references literally: set OPENBAO_RESOLVE_CONFIG=true first, or pass --keep to only copy the values.');

            return self::FAILURE;
        }

        $mount = $this->stringInput($this->option('mount')) ?? 'secret';
        $path = $this->path();
        $kv = $manager->connection()->kv($mount);

        $existing = $kv->find($path);
        $moving = array_intersect_key($values, array_flip($keys));
        $kv->put($path, array_merge($existing?->all() ?? [], $moving), cas: $existing->version->version ?? 0);

        $stored = $kv->get($path);
        foreach ($moving as $key => $value) {
            if ($stored->get($key) !== $value) {
                $this->components->error("OpenBao did not keep {$key} as written; .env is unchanged.");

                return self::FAILURE;
            }
        }

        $rows = [];
        foreach ($keys as $key) {
            $reference = "bao://{$mount}/{$path}#{$key}";
            $rows[] = [$key, $reference];
            if (! $this->option('keep')) {
                $file->set($key, $reference);
            }
        }

        if (! $this->option('keep')) {
            $file->save();

            // Read the file back the way Laravel will, and make sure no value survived.
            $saved = (new EnvFile($file->path))->values();
            foreach ($rows as [$key, $reference]) {
                if (($saved[$key] ?? null) !== $reference) {
                    $this->components->error("{$key} in {$file->path} still doesn't read as {$reference}. The values are safe in OpenBao; check the file by hand.");

                    return self::FAILURE;
                }
            }
        }

        table(['Variable', 'Now in OpenBao at'], $rows);
        $this->components->info($this->option('keep')
            ? 'Copied to OpenBao. The .env file still holds the values.'
            : 'Moved. '.basename($file->path).' now holds only references; run bao:check to confirm the app resolves them.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $values
     * @return list<string>|null
     */
    private function keys(array $values, EnvFile $file): ?array
    {
        $keys = $this->stringsInput($this->argument('keys'));

        $movable = array_keys(array_filter($values, fn (string $value, string $key): bool => $value !== ''
            && ! str_starts_with($value, 'bao://') && ! $this->staysInEnv($key), ARRAY_FILTER_USE_BOTH));

        if ($keys === []) {
            if (! $this->input->isInteractive()) {
                $this->components->error('Name the variables to move, e.g. php artisan bao:env:push STRIPE_SECRET MAIL_PASSWORD');

                return null;
            }

            /** @var list<string> $keys */
            $keys = multiselect('Which variables should move to OpenBao?', $movable, required: true, scroll: 15);
        }

        foreach ($keys as $key) {
            $problem = match (true) {
                ! array_key_exists($key, $values) => "{$key} is not in the environment file.",
                $file->occurrences($key) > 1 => "{$key} is set {$file->occurrences($key)} times in the environment file; Laravel uses the last one. Remove the others first.",
                $this->staysInEnv($key) => "{$key} has to stay in .env: the app needs it to reach OpenBao or to decrypt its cache.",
                str_starts_with($values[$key], 'bao://') => "{$key} already points at OpenBao.",
                default => null,
            };

            if ($problem !== null) {
                $this->components->error($problem);

                return null;
            }
        }

        return $keys;
    }

    private function staysInEnv(string $key): bool
    {
        return in_array($key, self::STAY_IN_ENV, true) || str_starts_with($key, 'OPENBAO_');
    }

    private function path(): string
    {
        $path = $this->stringInput($this->option('path'));
        if ($path !== null) {
            return trim($path, '/');
        }

        $name = config('app.name');
        $default = Str::slug(is_string($name) && $name !== '' ? $name : 'laravel').'/'.$this->laravel->environment();

        return $this->input->isInteractive()
            ? trim(text('Where in OpenBao?', default: $default, required: true, hint: 'A path in the '.($this->stringInput($this->option('mount')) ?? 'secret').'/ mount'), '/')
            : $default;
    }

    private function envFile(): EnvFile
    {
        return new EnvFile($this->stringInput($this->option('file')) ?? $this->laravel->environmentFilePath());
    }
}
