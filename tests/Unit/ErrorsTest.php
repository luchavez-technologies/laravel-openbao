<?php

use LuchTech\OpenBao\Exceptions\InvalidRequestException;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\Exceptions\SealedException;
use LuchTech\OpenBao\Exceptions\ServerException;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadSecret;
use Saloon\Http\Faking\MockResponse;

it('maps each answer to its own exception', function (MockResponse $response, string $class, string $message): void {
    try {
        mockedBao([ReadSecret::class => $response])->kv()->get('app/db');
        $this->fail('Expected an exception.');
    } catch (OpenBaoException $e) {
        expect($e)->toBeInstanceOf($class)
            ->and($e->getMessage())->toBe($message)
            ->and($e->method)->toBe('GET')
            ->and($e->path)->toBe('secret/data/app/db');
    }
})->with([
    'permission denied' => [MockResponse::make(['errors' => ['permission denied']], 403), PermissionDeniedException::class, 'OpenBao refused GET secret/data/app/db (403): permission denied'],
    'sealed' => [MockResponse::make(['errors' => ['Vault is sealed']], 503), SealedException::class, 'OpenBao refused GET secret/data/app/db (503): Vault is sealed'],
    'unavailable, not sealed' => [MockResponse::make(['errors' => ['standby']], 503), ServerException::class, 'OpenBao refused GET secret/data/app/db (503): standby'],
    'check-and-set mismatch' => [MockResponse::make(['errors' => ['check-and-set parameter did not match the current version']], 400), InvalidRequestException::class, 'OpenBao refused GET secret/data/app/db (400): check-and-set parameter did not match the current version'],
    'proxy HTML page' => [MockResponse::make('<html>Bad Gateway</html>', 502), ServerException::class, 'OpenBao refused GET secret/data/app/db (502): the server failed'],
]);

it('keeps the token out of the exception', function (): void {
    try {
        mockedBao([ReadSecret::class => MockResponse::make(['errors' => ['permission denied']], 403)])->kv()->get('app/db');
    } catch (OpenBaoException $e) {
        expect(print_r($e, true))->not->toContain('unit-test-token')
            ->and($e->getTraceAsString())->not->toContain('unit-test-token')
            ->and($e->getPrevious())->toBeNull();
    }
});
