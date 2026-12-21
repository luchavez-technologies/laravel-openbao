<?php

use LuchTech\OpenBao\Exceptions\NotFoundException;
use LuchTech\OpenBao\Http\Requests\KeyValue\DeleteLatestVersion;
use LuchTech\OpenBao\Http\Requests\KeyValue\DeleteMetadata;
use LuchTech\OpenBao\Http\Requests\KeyValue\DeleteVersions;
use LuchTech\OpenBao\Http\Requests\KeyValue\ListSecrets;
use LuchTech\OpenBao\Http\Requests\KeyValue\PatchSecret;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadMetadata;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadSecret;
use LuchTech\OpenBao\Http\Requests\KeyValue\WriteSecret;
use Saloon\Http\Faking\MockResponse;

it('reads the latest version of a secret', function (): void {
    $bao = mockedBao([ReadSecret::class => MockResponse::make(readSecretBody(['user' => 'app', 'password' => 'p2']))], $mock);

    $secret = $bao->kv()->get('app/db');

    expect($secret->get('password'))->toBe('p2')
        ->and($secret->get('missing', 'fallback'))->toBe('fallback')
        ->and($secret->keys())->toBe(['user', 'password'])
        ->and($secret->version->version)->toBe(2)
        ->and($secret->version->createdAt?->format('Y-m-d H:i:s.u'))->toBe('2026-12-21 14:49:20.368146')
        ->and($secret->version->isDeleted())->toBeFalse();

    $sent = sentWith($mock);
    expect($sent->getUrl())->toBe('https://bao.example.com/v1/secret/data/app/db')
        ->and($sent->headers()->get('X-Vault-Token'))->toBe('unit-test-token')
        ->and($sent->query()->all())->toBe([]);
});

it('reads a given version from another mount', function (): void {
    $bao = mockedBao([ReadSecret::class => MockResponse::make(readSecretBody(['a' => 'b'], 1))], $mock);

    $bao->kv('team-kv')->get('app/db', version: 1);

    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/team-kv/data/app/db')
        ->and(sentWith($mock)->query()->all())->toBe(['version' => 1]);
});

it('throws on a missing secret from get(), and returns null from find()', function (): void {
    $bao = mockedBao([ReadSecret::class => MockResponse::make(['errors' => []], 404)]);

    expect($bao->kv()->find('nope'))->toBeNull();
    $bao->kv()->get('nope');
})->throws(NotFoundException::class, 'OpenBao refused GET secret/data/nope (404): nothing is stored there');

it('writes values, with an optional check-and-set version', function (): void {
    $bao = mockedBao([WriteSecret::class => MockResponse::make(['data' => ['version' => 3, 'created_time' => '2026-12-21T14:49:20Z', 'deletion_time' => '', 'destroyed' => false]])], $mock);

    $written = $bao->kv()->put('app/db', ['password' => 's3cret'], cas: 2);

    expect($written->version)->toBe(3)
        ->and(json_encode(sentWith($mock)->body()?->all()))->toBe('{"data":{"password":"s3cret"},"options":{"cas":2}}')
        ->and(sentWith($mock)->getMethod()->value)->toBe('POST');
});

it('sends empty values as a JSON object, not an array', function (): void {
    $bao = mockedBao([WriteSecret::class => MockResponse::make(['data' => ['version' => 1]])], $mock);

    $bao->kv()->put('app/empty', []);

    expect(json_encode(sentWith($mock)->body()?->all()))->toBe('{"data":{}}');
});

it('patches with the merge-patch content type OpenBao requires', function (): void {
    $bao = mockedBao([PatchSecret::class => MockResponse::make(['data' => ['version' => 4]])], $mock);

    expect($bao->kv()->patch('app/db', ['password' => 'new'])->version)->toBe(4)
        ->and(sentWith($mock)->headers()->get('Content-Type'))->toBe('application/merge-patch+json')
        ->and(sentWith($mock)->getMethod()->value)->toBe('PATCH');
});

it('lists names under a path, and nothing when the path is empty', function (): void {
    $bao = mockedBao([ListSecrets::class => MockResponse::make(['data' => ['keys' => ['db', 'mail/']]])], $mock);

    expect($bao->kv()->list('app'))->toBe(['db', 'mail/'])
        ->and(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/secret/metadata/app')
        ->and(sentWith($mock)->query()->all())->toBe(['list' => 'true']);

    expect(mockedBao([ListSecrets::class => MockResponse::make(['errors' => []], 404)])->kv()->list())->toBe([]);
});

it('soft-deletes the latest version or the versions given', function (): void {
    $bao = mockedBao([
        DeleteLatestVersion::class => MockResponse::make('', 204),
        DeleteVersions::class => MockResponse::make('', 204),
    ], $mock);

    $bao->kv()->delete('app/db');
    $mock->assertSent(DeleteLatestVersion::class);

    $bao->kv()->delete('app/db', [1, 2]);
    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/secret/delete/app/db')
        ->and(sentWith($mock)->body()?->all())->toBe(['versions' => [1, 2]]);
});

it('refuses to destroy or undelete without naming versions', function (string $method): void {
    mockedBao([])->kv()->{$method}('app/db', []);
})->with(['destroy', 'undelete'])->throws(InvalidArgumentException::class, 'Name at least one version.');

it('reads metadata with every version in order', function (): void {
    $bao = mockedBao([ReadMetadata::class => MockResponse::make(['data' => [
        'current_version' => 2, 'oldest_version' => 1, 'max_versions' => 0, 'cas_required' => false,
        'created_time' => '2026-12-21T14:49:20.353520191Z', 'updated_time' => '2026-12-21T14:49:20.368146982Z',
        'custom_metadata' => ['owner' => 'billing'],
        'versions' => [
            '2' => ['created_time' => '2026-12-21T14:49:20.368146982Z', 'deletion_time' => '', 'destroyed' => false],
            '1' => ['created_time' => '2026-12-21T14:49:20.353520191Z', 'deletion_time' => '2026-12-21T15:00:00Z', 'destroyed' => true],
        ],
    ]])]);

    $metadata = $bao->kv()->metadata('app/db');

    expect($metadata->currentVersion)->toBe(2)
        ->and(array_keys($metadata->versions))->toBe([1, 2])
        ->and($metadata->versions[1]->destroyed)->toBeTrue()
        ->and($metadata->versions[1]->isDeleted())->toBeTrue()
        ->and($metadata->customMetadata)->toBe(['owner' => 'billing']);
});

it('purges a secret through its metadata', function (): void {
    $bao = mockedBao([DeleteMetadata::class => MockResponse::make('', 204)], $mock);

    $bao->kv()->purge('app/db');

    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/secret/metadata/app/db')
        ->and(sentWith($mock)->getMethod()->value)->toBe('DELETE');
});

it('encodes each path segment and refuses to step outside the mount', function (): void {
    $bao = mockedBao([ReadSecret::class => MockResponse::make(readSecretBody([]))], $mock);

    $bao->kv()->get('/team a/db?x#y/');
    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/secret/data/team%20a/db%3Fx%23y');

    $bao->kv()->get('app/../other');
})->throws(InvalidArgumentException::class, "cannot contain '.' or '..'");

it('sends the namespace header when a namespace is set', function (): void {
    $bao = mockedBao([ReadSecret::class => MockResponse::make(readSecretBody([]))], $mock, namespace: '/team-a/');

    $bao->kv()->get('app/db');

    expect(sentWith($mock)->headers()->get('X-Vault-Namespace'))->toBe('team-a');
});

it('reads and writes the default mount straight from the client', function (): void {
    $bao = mockedBao([
        MockResponse::make(['data' => ['version' => 1, 'created_time' => '', 'deletion_time' => '', 'destroyed' => false]]),
        MockResponse::make(readSecretBody(['k' => 'v'])),
    ], $mock);

    $bao->put('shop/stripe', ['k' => 'v']);
    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/secret/data/shop/stripe');

    expect($bao->usingKvMount('team')->get('shop/stripe')->get('k'))->toBe('v')
        ->and(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/team/data/shop/stripe');
});

it('keeps the default mount when the token or namespace changes', function (): void {
    $bao = mockedBao([MockResponse::make(readSecretBody(['k' => 'v']))], $mock);

    $bao->usingKvMount('team')->withToken('other')->withNamespace('ns')->get('x');

    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/team/data/x');
});
