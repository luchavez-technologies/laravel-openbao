<?php

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/*
 * These run against a real OpenBao dev server (see .github/workflows/integration.yml).
 * Locally: docker run --rm -p 8200:8200 openbao/openbao:2.7.4 server -dev \
 *   -dev-root-token-id=root -dev-listen-address=0.0.0.0:8200
 * then OPENBAO_ADDR=http://127.0.0.1:8200 OPENBAO_TOKEN=root vendor/bin/pest --group=integration
 */

function openBao(): PendingRequest
{
    return Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')
        ->withHeaders(['X-Vault-Token' => (string) getenv('OPENBAO_TOKEN')])
        ->acceptJson();
}

beforeEach(function (): void {
    if (! getenv('OPENBAO_ADDR')) {
        $this->markTestSkipped('Set OPENBAO_ADDR and OPENBAO_TOKEN to run against a real OpenBao server.');
    }
});

it('talks to an unsealed server of the expected version', function (): void {
    $health = openBao()->get('sys/health')->throw()->json();

    expect($health['initialized'])->toBeTrue()
        ->and($health['sealed'])->toBeFalse();

    if ($expected = getenv('OPENBAO_VERSION')) {
        expect($health['version'])->toBe($expected);
    }
});

it('takes the token only in the X-Vault-Token header', function (): void {
    $withBaoHeader = Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')
        ->withHeaders(['X-Bao-Token' => (string) getenv('OPENBAO_TOKEN')])
        ->get('sys/mounts');

    expect($withBaoHeader->status())->toBe(403)
        ->and(openBao()->get('sys/mounts')->status())->toBe(200);
});

it('round-trips a key-value v2 secret with versions', function (): void {
    $path = 'secret/data/ci/'.bin2hex(random_bytes(6));

    openBao()->post($path, ['data' => ['password' => 'first']])->throw();
    openBao()->post($path, ['data' => ['password' => 'second']])->throw();

    $latest = openBao()->get($path)->throw()->json('data');
    $first = openBao()->get($path, ['version' => 1])->throw()->json('data');

    expect($latest['data'])->toBe(['password' => 'second'])
        ->and($latest['metadata']['version'])->toBe(2)
        ->and($first['data'])->toBe(['password' => 'first']);
});
