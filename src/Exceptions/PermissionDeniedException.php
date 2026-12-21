<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * The token is missing, expired, or its policies don't allow this path.
 */
class PermissionDeniedException extends OpenBaoException
{
    protected static function defaultReason(int $status): string
    {
        return 'permission denied';
    }
}
