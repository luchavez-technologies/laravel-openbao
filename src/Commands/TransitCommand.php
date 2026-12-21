<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use LuchTech\OpenBao\Casts\Encrypted;

/**
 * Walks every row of a model and rewrites its Encrypted columns, without events or timestamps.
 *
 * @internal
 */
abstract class TransitCommand extends Command
{
    use ReadsInput;

    /**
     * The new stored value, or null to leave the row alone.
     */
    abstract protected function transform(Encrypted $cast, string $stored): ?string;

    protected function walk(): int
    {
        $model = $this->model();
        if ($model === null) {
            return self::FAILURE;
        }

        $casts = $this->encryptedColumns($model);
        if ($casts === []) {
            $this->components->error($model::class.' has no column cast with '.Encrypted::class.'.');

            return self::FAILURE;
        }

        $chunk = max(1, (int) ($this->stringInput($this->option('chunk')) ?? 200));
        $primaryKey = $model->getKeyName();

        foreach ($casts as $column => $cast) {
            $changed = 0;
            $this->components->task("{$model->getTable()}.{$column}", function () use ($model, $column, $cast, $chunk, $primaryKey, &$changed): void {
                $model->newQuery()->toBase()->whereNotNull($column)->select([$primaryKey, $column])
                    ->chunkById($chunk, function ($rows) use ($model, $column, $cast, $primaryKey, &$changed): void {
                        foreach ($rows as $row) {
                            $stored = $row->{$column};
                            $new = is_scalar($stored) ? $this->transform($cast, (string) $stored) : null;
                            if ($new !== null) {
                                $model->getConnection()->table($model->getTable())->where($primaryKey, $row->{$primaryKey})->update([$column => $new]);
                                $changed++;
                            }
                        }
                    }, $primaryKey);
            });
            $this->components->twoColumnDetail("  {$column}", "{$changed} row(s) updated");
        }

        return self::SUCCESS;
    }

    private function model(): ?Model
    {
        $name = $this->stringInput($this->argument('model')) ?? '';
        $class = class_exists($name) ? $name : 'App\\Models\\'.$name;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            $this->components->error("No Eloquent model '{$name}' (also tried {$class}).");

            return null;
        }

        return new $class;
    }

    /**
     * @return array<string, Encrypted>
     */
    private function encryptedColumns(Model $model): array
    {
        $only = $this->stringsInput($this->option('column'));
        $columns = [];

        foreach ($model->getCasts() as $column => $cast) {
            $encrypted = Encrypted::fromCastString($cast);
            if ($encrypted !== null && ($only === [] || in_array($column, $only, true))) {
                $columns[$column] = $encrypted;
            }
        }

        return $columns;
    }
}
