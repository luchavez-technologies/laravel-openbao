<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * OpenBao or something in front of it failed.
 */
class ServerException extends OpenBaoException
{
    protected static function defaultReason(int $status): string
    {
        return 'the server failed';
    }
}
