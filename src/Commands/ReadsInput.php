<?php

namespace LuchTech\OpenBao\Commands;

/**
 * Typed reads of arguments and options, whatever type the analyser infers for them.
 *
 * @internal
 */
trait ReadsInput
{
    protected function stringInput(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return list<string>
     */
    protected function stringsInput(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, fn (mixed $item): bool => is_string($item) && $item !== '')) : [];
    }
}
