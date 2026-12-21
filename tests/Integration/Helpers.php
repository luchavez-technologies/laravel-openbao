<?php

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use LuchTech\OpenBao\OpenBao;

/**
 * Root access to the test server, for setting up what a test needs. Not the package under test.
 */
function rootApi(): PendingRequest
{
    return Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')
        ->withHeaders(['X-Vault-Token' => (string) getenv('OPENBAO_TOKEN')]);
}

function engineBao(): OpenBao
{
    return OpenBao::make((string) getenv('OPENBAO_ADDR'), (string) getenv('OPENBAO_TOKEN'));
}

function mountEngine(string $path, string $type): void
{
    if (! array_key_exists("{$path}/", rootApi()->get('sys/mounts')->json('data') ?? [])) {
        rootApi()->post("sys/mounts/{$path}", ['type' => $type])->throw();
    }
}

/**
 * The it-pg database connection and the it-static role (Postgres user it_static), or skip the test.
 */
function postgresStaticRole(): void
{
    $dsn = getenv('OPENBAO_TEST_POSTGRES');
    if (! $dsn) {
        test()->markTestSkipped('Set OPENBAO_TEST_POSTGRES (a connection_url OpenBao can reach, with {{username}}/{{password}}) and OPENBAO_TEST_POSTGRES_PASSWORD.');
    }

    mountEngine('database', 'database');
    rootApi()->post('database/config/it-pg', [
        'plugin_name' => 'postgresql-database-plugin',
        'connection_url' => $dsn,
        'username' => 'postgres',
        'password' => (string) getenv('OPENBAO_TEST_POSTGRES_PASSWORD'),
        'allowed_roles' => '*',
    ])->throw();
    rootApi()->post('database/static-roles/it-static', ['db_name' => 'it-pg', 'username' => 'it_static', 'rotation_period' => '3600'])->throw();
}
