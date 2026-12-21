<?php

use Illuminate\Support\Facades\Cache;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Http\Requests\Auth\Login;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadSecret;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use LuchTech\OpenBao\OpenBao;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

function approleConnection(): void
{
    config()->set('cache.default', 'array');
    config()->set('openbao.connections.default', [
        'address' => 'https://bao.example.com',
        'auth' => ['driver' => 'approle', 'role_id' => 'role-1', 'secret_id' => 'secret-1'],
    ]);
}

afterEach(function (): void {
    MockClient::destroyGlobal();
});

it('uses the token from config as is', function (): void {
    config()->set('openbao.connections.default', ['address' => 'https://bao.example.com', 'auth' => ['driver' => 'token', 'token' => 'cfg-token']]);
    $mock = MockClient::global([ReadSecret::class => MockResponse::make(readSecretBody(['k' => 'v']))]);

    expect(Bao::kv()->get('app/db')->get('k'))->toBe('v')
        ->and($mock->getLastPendingRequest()?->headers()->get('X-Vault-Token'))->toBe('cfg-token');
    $mock->assertNotSent(Login::class);
});

it('logs in once and keeps the token, encrypted, in the cache', function (): void {
    approleConnection();
    $mock = MockClient::global([
        Login::class => loginResponse('cached-token', 600),
        ReadSecret::class => MockResponse::make(readSecretBody(['k' => 'v'])),
    ]);

    Bao::kv()->get('app/db');
    app(OpenBaoManager::class)->connection()->kv()->get('app/db');
    app()->forgetInstance(OpenBaoManager::class);
    Bao::clearResolvedInstances();
    Bao::kv()->get('app/db');

    $mock->assertSentCount(1, Login::class);
    $cached = collect(Cache::store('array')->getStore()->all())->implode(fn ($v) => is_string($v['value'] ?? null) ? $v['value'] : '');
    expect($cached)->not->toBe('')->not->toContain('cached-token');
})->skip(fn () => ! method_exists(Cache::store('array')->getStore(), 'all'), 'The array store cannot list its keys here.');

it('logs in again when the cached token is refused, and caches the new one', function (): void {
    approleConnection();
    $mock = MockClient::global([
        loginResponse('old-token', 600),
        MockResponse::make(['errors' => ['permission denied']], 403),
        loginResponse('new-token', 600),
        MockResponse::make(readSecretBody(['k' => 'v'])),
        MockResponse::make(readSecretBody(['k' => 'v'])),
    ]);

    expect(Bao::kv()->get('app/db')->get('k'))->toBe('v');

    app()->forgetInstance(OpenBaoManager::class);
    Bao::clearResolvedInstances();
    Bao::kv()->get('app/db');

    expect($mock->getLastPendingRequest()?->headers()->get('X-Vault-Token'))->toBe('new-token');
    $mock->assertSentCount(2, Login::class);
});

it('explains a missing setting by name', function (): void {
    config()->set('openbao.connections.default', ['address' => 'https://bao.example.com', 'auth' => ['driver' => 'approle', 'role_id' => 'r']]);

    Bao::kv();
})->throws(InvalidArgumentException::class, "OpenBao connection 'default' uses the approle login but has no auth.secret_id.");

it('refuses an unknown driver and an unknown connection', function (): void {
    config()->set('openbao.connections.default', ['address' => 'https://bao.example.com', 'auth' => ['driver' => 'magic']]);

    expect(fn () => Bao::kv())->toThrow(InvalidArgumentException::class, "unknown auth driver 'magic'")
        ->and(fn () => Bao::connection('nope'))->toThrow(InvalidArgumentException::class, "OpenBao connection 'nope' is not configured");
});

it('resolves the default connection from the container', function (): void {
    config()->set('openbao.connections.default', ['address' => 'https://bao.example.com', 'auth' => ['driver' => 'token', 'token' => 't']]);

    expect(app(OpenBao::class))->toBeInstanceOf(OpenBao::class)
        ->and(app(OpenBao::class)->connector()->address)->toBe('https://bao.example.com');
});

it('uses the kv_mount from config for the shortcuts', function (): void {
    config()->set('openbao.connections.default', ['address' => 'https://bao.example.com', 'kv_mount' => 'apps', 'auth' => ['driver' => 'token', 'token' => 't']]);
    $mock = MockClient::global([ReadSecret::class => MockResponse::make(readSecretBody(['k' => 'v']))]);

    Bao::get('shop/stripe');

    expect($mock->getLastPendingRequest()?->getUrl())->toBe('https://bao.example.com/v1/apps/data/shop/stripe');
});
