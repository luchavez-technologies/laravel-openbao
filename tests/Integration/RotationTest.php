<?php

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    if (! getenv('OPENBAO_ADDR')) {
        $this->markTestSkipped('Set OPENBAO_ADDR and OPENBAO_TOKEN to run against a real OpenBao server.');
    }

    postgresStaticRole();

    config()->set('openbao.connections.default', [
        'address' => getenv('OPENBAO_ADDR'),
        'auth' => ['driver' => 'token', 'token' => getenv('OPENBAO_TOKEN')],
    ]);
    config()->set('database.connections.rotating', [
        'driver' => 'pgsql',
        'host' => getenv('OPENBAO_TEST_POSTGRES_HOST') ?: '127.0.0.1',
        'port' => getenv('OPENBAO_TEST_POSTGRES_PORT') ?: '5432',
        'database' => 'postgres',
        'username' => 'stale-from-env',
        'password' => 'stale-from-env',
        'openbao' => ['role' => 'it-static'],
    ]);
    app()->forgetInstance('db');
    DB::clearResolvedInstances();
});

it('connects as the static role, and survives a rotation it was not told about', function (): void {
    expect(DB::connection('rotating')->scalar('select current_user'))->toBe('it_static');

    // An operator (or the rotation schedule) changes the password. The app's cached copy is now wrong.
    rootApi()->post('database/rotate-role/it-static', ['name' => 'it-static'])->throw();

    // The next connection (a new request, a queue worker reconnecting) must not fail.
    DB::purge('rotating');

    expect(DB::connection('rotating')->scalar('select current_user'))->toBe('it_static');
});

it('keeps using its open connection after a rotation', function (): void {
    $connection = DB::connection('rotating');
    expect($connection->scalar('select 1'))->toBe(1);

    rootApi()->post('database/rotate-role/it-static', ['name' => 'it-static'])->throw();

    expect($connection->scalar('select 2'))->toBe(2);
});
