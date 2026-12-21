<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * The path holds nothing: no secret, no version, or the mount doesn't exist.
 */
class NotFoundException extends OpenBaoException
{
    protected static function defaultReason(int $status): string
    {
        return 'nothing is stored there';
    }
}
