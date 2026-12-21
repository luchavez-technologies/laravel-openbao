<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * The server couldn't be reached: wrong address, DNS, TLS, a firewall, or a timeout.
 */
class ConnectionException extends OpenBaoException
{
    public static function unreachable(string $method, string $path, string $reason): static
    {
        return new static("Could not reach OpenBao for {$method} {$path}: {$reason}", $method, $path);
    }
}
