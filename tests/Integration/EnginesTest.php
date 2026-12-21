<?php

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use LuchTech\OpenBao\Exceptions\InvalidRequestException;
use LuchTech\OpenBao\OpenBao;
use LuchTech\OpenBao\Resources\Transit;

function engineApi(): PendingRequest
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
    if (! array_key_exists("{$path}/", engineApi()->get('sys/mounts')->json('data') ?? [])) {
        engineApi()->post("sys/mounts/{$path}", ['type' => $type])->throw();
    }
}

beforeEach(function (): void {
    if (! getenv('OPENBAO_ADDR')) {
        $this->markTestSkipped('Set OPENBAO_ADDR and OPENBAO_TOKEN to run against a real OpenBao server.');
    }
});

it('encrypts, decrypts, rotates and rewraps with transit', function (): void {
    mountEngine('transit', 'transit');
    $transit = engineBao()->transit();
    $key = 'it-'.bin2hex(random_bytes(4));

    $transit->createKey($key);
    $ciphertext = $transit->encrypt($key, "card 4242\0binary ✓");

    expect($ciphertext)->toStartWith('vault:v1:')
        ->and(Transit::isCiphertext($ciphertext))->toBeTrue()
        ->and($transit->decrypt($key, $ciphertext))->toBe("card 4242\0binary ✓");

    $transit->rotate($key);
    $rewrapped = $transit->rewrap($key, $ciphertext);

    expect($rewrapped)->toStartWith('vault:v2:')
        ->and($transit->decrypt($key, $rewrapped))->toBe("card 4242\0binary ✓")
        ->and($transit->key($key)->latestVersion)->toBe(2)
        ->and($transit->key($key)->type)->toBe('aes256-gcm96');

    expect(fn () => $transit->decrypt($key, 'vault:v1:Zm9v'))->toThrow(InvalidRequestException::class);
});

it('reads, rotates and leases database credentials from a real Postgres', function (): void {
    $dsn = getenv('OPENBAO_TEST_POSTGRES');
    if (! $dsn) {
        $this->markTestSkipped('Set OPENBAO_TEST_POSTGRES (a connection_url OpenBao can reach, with {{username}}/{{password}}) and OPENBAO_TEST_POSTGRES_PASSWORD.');
    }

    mountEngine('database', 'database');
    engineApi()->post('database/config/it-pg', [
        'plugin_name' => 'postgresql-database-plugin',
        'connection_url' => $dsn,
        'username' => 'postgres',
        'password' => (string) getenv('OPENBAO_TEST_POSTGRES_PASSWORD'),
        'allowed_roles' => '*',
    ])->throw();
    engineApi()->post('database/static-roles/it-static', ['db_name' => 'it-pg', 'username' => 'it_static', 'rotation_period' => '3600'])->throw();
    engineApi()->post('database/roles/it-dynamic', [
        'db_name' => 'it-pg',
        'creation_statements' => ['CREATE ROLE "{{name}}" WITH LOGIN PASSWORD \'{{password}}\' VALID UNTIL \'{{expiration}}\';'],
        'default_ttl' => '60s',
        'max_ttl' => '600s',
    ])->throw();

    $bao = engineBao();
    $before = $bao->database()->staticCredentials('it-static');

    expect($before->username)->toBe('it_static')
        ->and($before->password())->not->toBe('')
        ->and($before->isDynamic())->toBeFalse()
        ->and($before->rotatedAt)->not->toBeNull();

    $bao->database()->rotate('it-static');
    expect($bao->database()->staticCredentials('it-static')->password())->not->toBe($before->password());

    $dynamic = $bao->database()->credentials('it-dynamic');
    expect($dynamic->isDynamic())->toBeTrue()
        ->and($dynamic->username)->not->toBe('')
        ->and($dynamic->ttl)->toBe(60)
        ->and($dynamic->renewable)->toBeTrue();

    $lease = $bao->sys()->renewLease((string) $dynamic->leaseId, 120);
    expect($lease->id)->toBe($dynamic->leaseId)->and($lease->ttl)->toBe(120);

    $bao->sys()->revokeLease((string) $dynamic->leaseId);
    expect(fn () => $bao->sys()->renewLease((string) $dynamic->leaseId))->toThrow(InvalidRequestException::class);
});
