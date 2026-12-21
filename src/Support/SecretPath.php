<?php

namespace LuchTech\OpenBao\Support;

use InvalidArgumentException;

/**
 * Turns a user-supplied path into URL segments, refusing anything that could step outside its mount.
 */
final class SecretPath
{
    public static function encode(string $path, bool $allowEmpty = false): string
    {
        $segments = array_values(array_filter(explode('/', $path), fn (string $segment): bool => $segment !== ''));

        if ($segments === [] && ! $allowEmpty) {
            throw new InvalidArgumentException('A secret path cannot be empty.');
        }

        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..') {
                throw new InvalidArgumentException("A secret path cannot contain '.' or '..' segments: {$path}");
            }
        }

        return implode('/', array_map(rawurlencode(...), $segments));
    }

    public static function mount(string $mount): string
    {
        return self::encode($mount);
    }
}
