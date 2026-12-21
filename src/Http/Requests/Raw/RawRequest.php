<?php

namespace LuchTech\OpenBao\Http\Requests\Raw;

use InvalidArgumentException;
use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Enums\Method;

/**
 * Any endpoint, without a body. Built by OpenBao::request().
 *
 * @internal
 */
class RawRequest extends OpenBaoRequest
{
    public readonly string $path;

    public function __construct(string $method, string $path)
    {
        $this->method = Method::tryFrom(strtoupper($method)) ?? throw new InvalidArgumentException("'{$method}' is not an HTTP method.");
        $this->path = self::relative($path);
    }

    public function resolveEndpoint(): string
    {
        return '/'.$this->path;
    }

    /**
     * Relative to /v1, which the connector adds: "/v1/sys/mounts" and "sys/mounts" are the same endpoint.
     */
    protected static function relative(string $path): string
    {
        $path = trim($path, '/');
        $path = $path === 'v1' ? '' : (str_starts_with($path, 'v1/') ? substr($path, 3) : $path);

        if ($path === '' || str_contains($path, '..')) {
            throw new InvalidArgumentException("'{$path}' is not an OpenBao API path.");
        }

        return $path;
    }
}
