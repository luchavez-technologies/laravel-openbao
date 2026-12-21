<?php

use Illuminate\Support\Facades\Http;
use LuchTech\OpenBao\Exceptions\ConnectionException;
use LuchTech\OpenBao\Exceptions\InvalidRequestException;
use LuchTech\OpenBao\Exceptions\NotFoundException;
use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\OpenBao;

/*
 * These run against a real OpenBao dev server (see .github/workflows/integration.yml).
 * Locally: docker run --rm -p 8200:8200 openbao/openbao:2.7.4 server -dev \
 *   -dev-root-token-id=root -dev-listen-address=0.0.0.0:8200
 * then OPENBAO_ADDR=http://127.0.0.1:8200 OPENBAO_TOKEN=root vendor/bin/pest --group=integration
 */

function realBao(): OpenBao
{
    return OpenBao::make((string) getenv('OPENBAO_ADDR'), token: (string) getenv('OPENBAO_TOKEN'));
}

function uniquePath(string $prefix = 'ci'): string
{
    return $prefix.'/'.bin2hex(random_bytes(6));
}

beforeEach(function (): void {
    if (! getenv('OPENBAO_ADDR')) {
        $this->markTestSkipped('Set OPENBAO_ADDR and OPENBAO_TOKEN to run against a real OpenBao server.');
    }
});

it('talks to an unsealed server of the expected version', function (): void {
    $health = realBao()->sys()->health();
    $seal = realBao()->sys()->sealStatus();

    expect($health->isReady())->toBeTrue()
        ->and($seal->sealed)->toBeFalse();

    if ($expected = getenv('OPENBAO_VERSION')) {
        expect($health->version)->toBe($expected);
    }
});

it('takes the token only in the X-Vault-Token header', function (): void {
    $withBaoHeader = Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')
        ->withHeaders(['X-Bao-Token' => (string) getenv('OPENBAO_TOKEN')])
        ->get('sys/mounts');

    expect($withBaoHeader->status())->toBe(403);
});

it('runs a key-value secret through its whole life', function (): void {
    $kv = realBao()->kv();
    $path = uniquePath();

    expect($kv->put($path, ['user' => 'app', 'password' => 'first'], cas: 0)->version)->toBe(1)
        ->and($kv->put($path, ['user' => 'app', 'password' => 'second'])->version)->toBe(2)
        ->and($kv->patch($path, ['password' => 'third'])->version)->toBe(3);

    $latest = $kv->get($path);
    expect($latest->all())->toBe(['password' => 'third', 'user' => 'app'])
        ->and($latest->version->version)->toBe(3)
        ->and($kv->get($path, version: 1)->get('password'))->toBe('first');

    expect($kv->list(dirname($path)))->toContain(basename($path));

    $kv->delete($path);
    expect($kv->find($path))->toBeNull();
    $kv->undelete($path, [3]);
    expect($kv->get($path)->get('password'))->toBe('third');

    $kv->destroy($path, [1]);
    $metadata = $kv->metadata($path);
    expect($metadata->currentVersion)->toBe(3)
        ->and($metadata->versions[1]->destroyed)->toBeTrue()
        ->and($metadata->versions[3]->destroyed)->toBeFalse();

    $kv->purge($path);
    expect($kv->find($path))->toBeNull()
        ->and($kv->list(dirname($path)))->not->toContain(basename($path));
});

it('refuses a write whose check-and-set version is stale', function (): void {
    $kv = realBao()->kv();
    $path = uniquePath();
    $kv->put($path, ['a' => 'b']);

    $kv->put($path, ['a' => 'c'], cas: 0);
})->throws(InvalidRequestException::class, 'check-and-set parameter did not match the current version');

it('throws NotFoundException for nothing, and an empty list', function (): void {
    expect(realBao()->kv()->list(uniquePath('nothing-here')))->toBe([]);

    realBao()->kv()->get(uniquePath('nothing-here'));
})->throws(NotFoundException::class);

it('throws PermissionDeniedException for a bad token', function (): void {
    realBao()->withToken('not-a-real-token')->kv()->get('anything');
})->throws(PermissionDeniedException::class, 'permission denied');

it('throws ConnectionException when nothing listens', function (): void {
    OpenBao::make('http://127.0.0.1:1', token: 'x', connectTimeout: 2)->sys()->health();
})->throws(ConnectionException::class, 'Could not reach OpenBao for GET sys/health');

it('works inside a namespace', function (): void {
    $namespace = 'ns'.bin2hex(random_bytes(4));
    $root = Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')
        ->withHeaders(['X-Vault-Token' => (string) getenv('OPENBAO_TOKEN')]);
    $root->post("sys/namespaces/{$namespace}", ['custom_metadata' => ['purpose' => 'ci']])->throw();
    $root->withHeaders(['X-Vault-Namespace' => $namespace])
        ->post('sys/mounts/kv', ['type' => 'kv', 'options' => ['version' => '2']])->throw();

    $scoped = realBao()->withNamespace($namespace)->kv('kv');
    $scoped->put('app/db', ['password' => 'in-namespace']);

    expect($scoped->get('app/db')->get('password'))->toBe('in-namespace')
        ->and(realBao()->kv('kv')->find('app/db'))->toBeNull();
});

it('manages a mount through request(), for endpoints without a method of their own', function (): void {
    $bao = engineBao();
    $bao->request('DELETE', 'sys/mounts/ci-raw');

    expect($bao->request('POST', '/v1/sys/mounts/ci-raw', ['type' => 'kv', 'options' => ['version' => '2']]))->toBe([])
        ->and($bao->request('GET', 'sys/mounts')['data']['ci-raw/']['type'] ?? null)->toBe('kv');

    $bao->kv('ci-raw')->put('a', ['k' => 'v']);
    expect($bao->kv('ci-raw')->get('a')->get('k'))->toBe('v');

    $bao->request('DELETE', 'sys/mounts/ci-raw');
    expect($bao->request('GET', 'sys/mounts')['data'])->not->toHaveKey('ci-raw/');
});
