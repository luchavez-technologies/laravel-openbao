<?php

use LuchTech\OpenBao\Exceptions\InvalidRequestException;
use LuchTech\OpenBao\Exceptions\NotFoundException;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Http\Requests\Sys\SealStatus;
use LuchTech\OpenBao\OpenBao;
use PHPUnit\Framework\AssertionFailedError;

it('serves seeded secrets and records reads', function (): void {
    $bao = Bao::fake(['secret' => ['app/stripe' => ['key' => 'sk_test']]]);

    expect(Bao::kv()->get('app/stripe')->get('key'))->toBe('sk_test')
        ->and(app(OpenBao::class))->toBe($bao);

    $bao->assertRead('app/stripe');
    $bao->assertNothingWritten();
});

it('behaves like OpenBao: versions, patch, check-and-set, list, delete', function (): void {
    $bao = Bao::fake();
    $kv = Bao::kv();

    expect($kv->put('app/db', ['user' => 'u', 'password' => 'one'])->version)->toBe(1)
        ->and($kv->patch('app/db', ['password' => 'two'])->version)->toBe(2)
        ->and($kv->get('app/db')->all())->toBe(['user' => 'u', 'password' => 'two'])
        ->and($kv->get('app/db', version: 1)->get('password'))->toBe('one')
        ->and($kv->list('app'))->toBe(['db'])
        ->and($kv->list())->toBe(['app/'])
        ->and($kv->metadata('app/db')->currentVersion)->toBe(2);

    expect(fn () => $kv->put('app/db', ['x' => 'y'], cas: 1))->toThrow(InvalidRequestException::class);

    $kv->delete('app/db');
    expect($kv->find('app/db'))->toBeNull();
    $kv->undelete('app/db', [2]);
    expect($kv->get('app/db')->get('password'))->toBe('two');

    $kv->purge('app/db');
    expect(fn () => $kv->get('app/db'))->toThrow(NotFoundException::class);

    $bao->assertWritten('app/db', fn (array $values): bool => ($values['password'] ?? null) === 'two');
    $bao->assertDeleted('app/db');
});

it('fails a test whose expectation was not met', function (): void {
    Bao::fake()->assertWritten('app/never');
})->throws(AssertionFailedError::class, 'Expected a write to secret/app/never.');

it('answers anything else with respond(), or says how to', function (): void {
    $bao = Bao::fake()->respond(SealStatus::class, ['type' => 'shamir', 'sealed' => true, 't' => 3, 'n' => 5]);

    expect(Bao::sys()->sealStatus()->sealed)->toBeTrue()
        ->and(Bao::sys()->health()->isReady())->toBeTrue();

    $bao->assertSent(SealStatus::class);
});

it('works through the shortcuts, and a configured default mount', function (): void {
    $bao = Bao::fake(['secret' => ['shop/stripe' => ['secret' => 'sk']]]);

    expect(Bao::get('shop/stripe')->get('secret'))->toBe('sk')
        ->and(Bao::find('shop/none'))->toBeNull()
        ->and(Bao::list('shop'))->toBe(['stripe']);

    Bao::put('teams/1/shopify', ['access_token' => 'shpat']);
    Bao::patch('teams/1/shopify', ['shop' => 'acme']);
    Bao::delete('shop/stripe');

    $bao->assertWritten('teams/1/shopify', fn (array $v): bool => ($v['shop'] ?? null) === 'acme');
    $bao->assertDeleted('shop/stripe');
});

it('answers request() with what respondTo() gave it, and records each call', function (): void {
    $bao = Bao::fake()->respondTo('GET', '/v1/sys/policies/acl/app', ['data' => ['policy' => 'path "secret/*" {}']]);

    expect(Bao::request('GET', 'sys/policies/acl/app'))->toBe(['data' => ['policy' => 'path "secret/*" {}']])
        ->and(Bao::request('POST', 'sys/mounts/team', ['type' => 'kv']))->toBe([]);

    $bao->assertRequested('GET', 'sys/policies/acl/app');
    $bao->assertRequested('POST', '/v1/sys/mounts/team', fn (?array $body): bool => $body === ['type' => 'kv']);
});
