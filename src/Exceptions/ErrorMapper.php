<?php

namespace LuchTech\OpenBao\Exceptions;

/**
 * @internal
 */
final class ErrorMapper
{
    /**
     * @param  list<string>  $errors
     */
    public static function map(string $method, string $path, int $status, array $errors): OpenBaoException
    {
        $sealed = $status === 503 && array_filter($errors, fn (string $e): bool => str_contains(strtolower($e), 'sealed')) !== [];

        return match (true) {
            $sealed => SealedException::forResponse($method, $path, $status, $errors),
            $status === 404 => NotFoundException::forResponse($method, $path, $status, $errors),
            $status === 401, $status === 403 => PermissionDeniedException::forResponse($method, $path, $status, $errors),
            $status >= 400 && $status < 500 => InvalidRequestException::forResponse($method, $path, $status, $errors),
            default => ServerException::forResponse($method, $path, $status, $errors),
        };
    }

    /**
     * OpenBao answers `{"errors": [...]}`. A proxy in front may answer HTML: then there are no errors to show.
     *
     * @return list<string>
     */
    public static function errorsFrom(string $body): array
    {
        $decoded = json_decode($body, true);
        if (! is_array($decoded) || ! is_array($decoded['errors'] ?? null)) {
            return [];
        }

        return array_values(array_map(
            fn (string $error): string => mb_strimwidth($error, 0, 300, '…'),
            array_filter($decoded['errors'], is_string(...)),
        ));
    }
}
