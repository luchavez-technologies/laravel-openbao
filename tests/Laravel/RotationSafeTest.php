<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LuchTech\OpenBao\Exceptions\ConnectionException;
use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Http\Requests\Database\ReadStaticCredentials;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadSecret;
use LuchTech\OpenBao\Laravel\ConfigResolver;
use LuchTech\OpenBao\Laravel\DatabaseCredentialResolver;
use LuchTech\OpenBao\Laravel\OpenBaoManager;

function rotationResolver(): DatabaseCredentialResolver
{
    return new DatabaseCredentialResolver(app(OpenBaoManager::class));
}

it('caches database credentials until asked for fresh ones', function (): void {
    $bao = Bao::fake()->withDatabaseRole('app', 'app_user', 'first');

    expect(rotationResolver()->credentials(['role' => 'app']))->toBe(['username' => 'app_user', 'password' => 'first']);
    Bao::database()->rotate('app');

    expect(rotationResolver()->credentials(['role' => 'app'])['password'])->toBe('first')
        ->and(rotationResolver()->credentials(['role' => 'app'], fresh: true)['password'])->not->toBe('first');

    expect(array_filter($bao->sent(), fn ($r) => $r instanceof ReadStaticCredentials))->toHaveCount(2);
});

it('needs a role', function (): void {
    Bao::fake();

    rotationResolver()->credentials(['mount' => 'database']);
})->throws(InvalidArgumentException::class, "need a 'role'");

it('recognises a refused password from Postgres, MySQL and SQL Server', function (string $message, bool $expected): void {
    expect(DatabaseCredentialResolver::isAuthenticationFailure(new PDOException($message)))->toBe($expected);
})->with([
    ['SQLSTATE[08006] [7] connection to server at "127.0.0.1", port 5432 failed: FATAL:  password authentication failed for user "app"', true],
    ["SQLSTATE[HY000] [1045] Access denied for user 'app'@'10.0.0.1' (using password: YES)", true],
    ["SQLSTATE[28000]: [Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Login failed for user 'app'.", true],
    ['SQLSTATE[08006] [7] connection to server at "127.0.0.1", port 5432 failed: Connection refused', false],
    ['SQLSTATE[42P01]: Undefined table: relation "users" does not exist', false],
]);

it('connects with credentials from OpenBao', function (): void {
    Bao::fake()->withDatabaseRole('app', 'app_user', 'pw');
    config()->set('database.connections.bao-sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'openbao' => ['role' => 'app']]);
    app()->forgetInstance('db');
    DB::clearResolvedInstances();

    expect(DB::connection('bao-sqlite')->select('select 1 as one')[0]->one)->toBe(1);
});

it('connects as usual once the openbao key is removed at runtime', function (): void {
    $bao = Bao::fake()->withDatabaseRole('app', 'app_user', 'pw');
    config()->set('database.connections.bao-off', ['driver' => 'sqlite', 'database' => ':memory:', 'openbao' => ['role' => 'app']]);
    app()->forgetInstance('db');
    DB::clearResolvedInstances();
    DB::connection('bao-off')->select('select 1');
    $bao->assertSent(ReadStaticCredentials::class);

    $after = Bao::fake();
    config()->set('database.connections.bao-off.openbao', null);
    DB::purge('bao-off');

    expect(DB::connection('bao-off')->select('select 1 as one')[0]->one)->toBe(1);
    $after->assertNotSent(ReadStaticCredentials::class);
});

/** A sqlite connection that gets its login from OpenBao, which can't answer. */
function unreachableBaoConnection(string $name, array $openbao, ?string $password = 'delivered-password'): void
{
    Bao::fake()->respond(ReadStaticCredentials::class, fn () => throw ConnectionException::unreachable('GET', 'database/static-creds/app', 'connection refused'));
    config()->set("database.connections.{$name}", ['driver' => 'sqlite', 'database' => ':memory:', 'username' => 'app', 'password' => $password, 'openbao' => $openbao]);
    app()->forgetInstance('db');
    DB::clearResolvedInstances();
}

it('connects with its configured password when OpenBao is unreachable and fallback is on', function (): void {
    Log::spy();
    unreachableBaoConnection('fallback-on', ['role' => 'app', 'fallback' => true]);

    expect(DB::connection('fallback-on')->select('select 1 as one')[0]->one)->toBe(1);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, "database connection 'fallback-on'"))->once();
});

it('fails when OpenBao is unreachable without fallback, or with no password to fall back on', function (array $openbao, ?string $password): void {
    unreachableBaoConnection('fallback-off', $openbao, $password);

    DB::connection('fallback-off')->select('select 1');
})->with([
    'fallback off' => [['role' => 'app'], 'delivered-password'],
    'no configured password' => [['role' => 'app', 'fallback' => true], ''],
])->throws(QueryException::class, 'Could not reach OpenBao for GET database/static-creds/app');

it('never falls back when OpenBao refuses: that is a setup mistake, not an outage', function (): void {
    Bao::fake()->respond(ReadStaticCredentials::class, fn () => throw PermissionDeniedException::forResponse('GET', 'database/static-creds/app', 403, ['permission denied']));
    config()->set('database.connections.refused', ['driver' => 'sqlite', 'database' => ':memory:', 'password' => 'p', 'openbao' => ['role' => 'app', 'fallback' => true]]);
    app()->forgetInstance('db');
    DB::clearResolvedInstances();

    DB::connection('refused')->select('select 1');
})->throws(QueryException::class, 'OpenBao refused GET database/static-creds/app (403)');

it('refuses read/write connections for now', function (): void {
    Bao::fake();
    config()->set('database.connections.bao-rw', ['driver' => 'sqlite', 'database' => ':memory:', 'read' => [], 'openbao' => ['role' => 'app']]);
    app()->forgetInstance('db');
    DB::clearResolvedInstances();

    DB::connection('bao-rw');
})->throws(InvalidArgumentException::class, 'does not support read/write connections yet');

it('replaces bao:// references in config, reading each secret once', function (): void {
    $bao = Bao::fake(['secret' => ['myapp/stripe' => ['key' => 'pk', 'secret' => 'sk'], 'myapp/mail' => ['password' => 'mp']]]);
    config()->set('services.stripe', ['key' => 'bao://secret/myapp/stripe#key', 'secret' => 'bao://secret/myapp/stripe#secret']);
    config()->set('mail.mailers.smtp.password', 'bao://secret/myapp/mail#password');

    expect((new ConfigResolver(app(OpenBaoManager::class)))->resolve(config()))->toBe(3)
        ->and(config('services.stripe'))->toBe(['key' => 'pk', 'secret' => 'sk'])
        ->and(config('mail.mailers.smtp.password'))->toBe('mp');

    expect(array_filter($bao->sent(), fn ($r) => $r instanceof ReadSecret))->toHaveCount(2);

    config()->set('services.stripe.key', 'bao://secret/myapp/stripe#key');
    (new ConfigResolver(app(OpenBaoManager::class)))->resolve(config());
    expect(array_filter($bao->sent(), fn ($r) => $r instanceof ReadSecret))->toHaveCount(2);
});

it('names the config key when a reference points at nothing', function (): void {
    Bao::fake(['secret' => ['myapp/stripe' => ['key' => 'pk']]]);
    config()->set('services.stripe.secret', 'bao://secret/myapp/stripe#secret');

    (new ConfigResolver(app(OpenBaoManager::class)))->resolve(config());
})->throws(RuntimeException::class, "Config 'services.stripe.secret' points at bao://secret/myapp/stripe#secret, but that secret has no key 'secret'.");

it('explains a malformed reference', function (): void {
    ConfigResolver::parse('bao://secret-without-key');
})->throws(RuntimeException::class, 'Use bao://<mount>/<path>#<key>');

it('leaves references alone while caching config, repairing the app, or running its own commands', function (array $argv, bool $leaves): void {
    expect(ConfigResolver::leavesReferences($argv))->toBe($leaves);
})->with([
    'config:cache' => [['artisan', 'config:cache'], true],
    'optimize' => [['artisan', 'optimize'], true],
    'config:clear' => [['artisan', 'config:clear'], true],
    'optimize:clear' => [['artisan', '--env=production', 'optimize:clear'], true],
    'composer\'s package:discover' => [['artisan', 'package:discover', '--ansi'], true],
    'bao:check' => [['artisan', 'bao:check'], true],
    'a worker' => [['artisan', 'queue:work'], false],
    'a command merely named after one' => [['artisan', 'queue:work', '--name=optimize'], false],
    'no command' => [['artisan'], false],
]);

it('names the config key whose reference cannot be read', function (): void {
    Bao::fake();
    config()->set('services.ses.secret', 'bao://secret/shop/missing#X');

    (new ConfigResolver(app(OpenBaoManager::class)))->resolve(config());
})->throws(RuntimeException::class, "Config 'services.ses.secret' points at bao://secret/shop/missing#X, which could not be read");
