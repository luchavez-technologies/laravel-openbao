<?php

namespace LuchTech\OpenBao\Http\Requests;

use LuchTech\OpenBao\Support\SecretPath;
use Saloon\Http\Request;

/**
 * @internal
 */
abstract class OpenBaoRequest extends Request
{
    /**
     * The path relative to `/v1`, for error messages. Never includes the query string.
     */
    public function describe(): string
    {
        return ltrim($this->resolveEndpoint(), '/');
    }

    protected static function under(string $mount, string $area, string $path, bool $allowEmpty = false): string
    {
        $encoded = SecretPath::encode($path, $allowEmpty);

        return '/'.SecretPath::mount($mount).'/'.$area.($encoded === '' ? '' : '/'.$encoded);
    }
}
