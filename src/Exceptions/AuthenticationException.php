<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * Logging in failed: wrong credentials, an unknown role, or the auth method isn't enabled at that mount.
 */
class AuthenticationException extends OpenBaoException
{
    public static function failed(string $method, string $mount, ?OpenBaoException $cause): static
    {
        $reason = $cause === null ? 'no token came back' : ($cause->errors === [] ? "status {$cause->status}" : implode('; ', $cause->errors));

        return new static(
            "Could not log in to OpenBao with {$method} at auth/{$mount}: {$reason}",
            'POST',
            "auth/{$mount}/login",
            $cause->status ?? 0,
            $cause->errors ?? [],
        );
    }
}
