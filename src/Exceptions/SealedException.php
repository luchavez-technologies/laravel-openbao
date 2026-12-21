<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * The server is sealed: nothing can be read or written until it is unsealed.
 */
class SealedException extends OpenBaoException
{
    protected static function defaultReason(int $status): string
    {
        return 'the server is sealed';
    }
}
