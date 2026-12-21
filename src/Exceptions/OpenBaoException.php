<?php

namespace LuchTech\OpenBao\Exceptions;

use RuntimeException;

/**
 * Every error this package throws extends this one.
 *
 * It holds only the method, the path, the status and OpenBao's own error strings: never the
 * request or the response, so a token or a secret value can't ride along into a log.
 */
class OpenBaoException extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    final public function __construct(
        string $message,
        public readonly string $method = '',
        public readonly string $path = '',
        public readonly int $status = 0,
        public readonly array $errors = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @param  list<string>  $errors
     */
    public static function forResponse(string $method, string $path, int $status, array $errors): static
    {
        $reason = $errors === [] ? static::defaultReason($status) : implode('; ', $errors);

        return new static("OpenBao refused {$method} {$path} ({$status}): {$reason}", $method, $path, $status, $errors);
    }

    protected static function defaultReason(int $status): string
    {
        return 'no reason given';
    }
}
