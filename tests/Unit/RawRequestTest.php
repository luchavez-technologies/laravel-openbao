<?php

use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\Http\Requests\Raw\RawBodyRequest;
use LuchTech\OpenBao\Http\Requests\Raw\RawRequest;
use Saloon\Http\Faking\MockResponse;

it('calls any endpoint and returns its JSON', function (): void {
    $bao = mockedBao([RawRequest::class => MockResponse::make(['data' => ['secret/' => ['type' => 'kv']]])], $mock);

    expect($bao->request('GET', 'sys/mounts'))->toBe(['data' => ['secret/' => ['type' => 'kv']]]);

    $sent = sentWith($mock);
    expect($sent->getMethod()->value)->toBe('GET')
        ->and($sent->getUrl())->toBe('https://bao.example.com/v1/sys/mounts')
        ->and((string) $sent->body())->toBe('')
        ->and($sent->headers()->get('X-Vault-Token'))->toBe('unit-test-token');
});

it('takes paths with or without /v1', function (string $path): void {
    $bao = mockedBao([RawRequest::class => MockResponse::make([], 204)], $mock);
    $bao->request('delete', $path);

    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/sys/policies/acl/app')
        ->and(sentWith($mock)->getMethod()->value)->toBe('DELETE');
})->with(['/v1/sys/policies/acl/app', 'v1/sys/policies/acl/app', '/sys/policies/acl/app', 'sys/policies/acl/app']);

it('sends a body as JSON, and an empty one as {}', function (array $body, string $json): void {
    $bao = mockedBao([RawBodyRequest::class => MockResponse::make('', 204)], $mock);

    expect($bao->request('POST', 'sys/mounts/team', $body))->toBe([]);
    expect((string) sentWith($mock)->body())->toBe($json)
        ->and(sentWith($mock)->headers()->get('Content-Type'))->toBe('application/json');
})->with([
    'a body' => [['type' => 'kv', 'options' => ['version' => '2']], '{"type":"kv","options":{"version":"2"}}'],
    'an empty one' => [[], '{}'],
]);

it('throws the same exceptions as every other call', function (): void {
    $bao = mockedBao([RawRequest::class => MockResponse::make(['errors' => ['permission denied']], 403)]);

    $bao->request('GET', 'sys/policies/acl');
})->throws(PermissionDeniedException::class, 'OpenBao refused GET sys/policies/acl (403): permission denied');

it('refuses a path that is not an API path', function (string $path): void {
    mockedBao([])->request('GET', $path);
})->throws(InvalidArgumentException::class)->with(['', '/v1/', 'sys/../secret']);

it('refuses something that is not an HTTP method', function (): void {
    mockedBao([])->request('FETCH', 'sys/mounts');
})->throws(InvalidArgumentException::class, "'FETCH' is not an HTTP method.");
