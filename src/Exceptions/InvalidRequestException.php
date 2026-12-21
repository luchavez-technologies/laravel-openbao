<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * OpenBao rejected the request itself: bad input, or a check-and-set version that no longer matches.
 */
class InvalidRequestException extends OpenBaoException
{
    protected static function defaultReason(int $status): string
    {
        return 'the request was invalid';
    }
}
