<?php

use LuchTech\OpenBao\Facades\Bao;

function envCommandsSetup(): string
{
    config()->set('openbao.resolve_config.enabled', true);
    config()->set('app.name', 'My Shop');

    return commandEnvFile("APP_KEY=base64:abc\nAPP_NAME=\"My Shop\"\nSTRIPE_SECRET=sk_live_123\nMAIL_PASSWORD=\"p@ss word\"\nOPENBAO_TOKEN=t\n");
}

it('moves variables into OpenBao and leaves references behind', function (): void {
    $bao = Bao::fake(['secret' => ['my-shop/testing' => ['ALREADY' => 'there']]]);
    $env = envCommandsSetup();

    $this->artisan('bao:env:push', ['keys' => ['STRIPE_SECRET', 'MAIL_PASSWORD'], '--file' => $env, '--no-interaction' => true])->assertSuccessful();

    expect(Bao::kv()->get('my-shop/testing')->all())->toBe(['ALREADY' => 'there', 'STRIPE_SECRET' => 'sk_live_123', 'MAIL_PASSWORD' => 'p@ss word'])
        ->and(file_get_contents($env))->toContain('STRIPE_SECRET="bao://secret/my-shop/testing#STRIPE_SECRET"')
        ->toContain('MAIL_PASSWORD="bao://secret/my-shop/testing#MAIL_PASSWORD"')
        ->not->toContain('sk_live_123')
        ->toContain('APP_KEY=base64:abc');
});

it('pulls them back, the reverse of push', function (): void {
    Bao::fake();
    $env = envCommandsSetup();
    $before = file_get_contents($env);

    $this->artisan('bao:env:push', ['keys' => ['STRIPE_SECRET', 'MAIL_PASSWORD'], '--file' => $env, '--path' => 'shop/prod'])->assertSuccessful();
    $this->artisan('bao:env:pull', ['--file' => $env, '--force' => true])->assertSuccessful();

    expect(file_get_contents($env))->toBe($before);
});

it('copies only, with --keep', function (): void {
    Bao::fake();
    $env = envCommandsSetup();
    config()->set('openbao.resolve_config.enabled', false);

    $this->artisan('bao:env:push', ['keys' => ['STRIPE_SECRET'], '--file' => $env, '--keep' => true, '--path' => 'shop'])->assertSuccessful();

    expect(Bao::kv()->get('shop')->get('STRIPE_SECRET'))->toBe('sk_live_123')
        ->and(file_get_contents($env))->toContain('STRIPE_SECRET=sk_live_123');
});

it('refuses what would break the app', function (array $arguments, string $message, bool $resolve = true): void {
    Bao::fake();
    $env = envCommandsSetup();
    config()->set('openbao.resolve_config.enabled', $resolve);

    $this->artisan('bao:env:push', $arguments + ['--file' => $env])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(file_get_contents($env))->toContain('STRIPE_SECRET=sk_live_123');
})->with([
    'the app key' => [['keys' => ['APP_KEY']], 'APP_KEY has to stay in .env'],
    'its own login' => [['keys' => ['OPENBAO_TOKEN']], 'OPENBAO_TOKEN has to stay in .env'],
    'a missing key' => [['keys' => ['NOPE']], 'NOPE is not in the environment file'],
    'no resolution' => [['keys' => ['STRIPE_SECRET']], 'set OPENBAO_RESOLVE_CONFIG=true first', false],
    'nothing named' => [['--no-interaction' => true], 'Name the variables to move'],
]);

it('will not write plain secrets to disk without asking', function (): void {
    Bao::fake();
    $env = envCommandsSetup();
    $this->artisan('bao:env:push', ['keys' => ['STRIPE_SECRET'], '--file' => $env, '--path' => 'shop'])->assertSuccessful();

    $this->artisan('bao:env:pull', ['--file' => $env, '--no-interaction' => true])->assertFailed();

    expect(file_get_contents($env))->toContain('STRIPE_SECRET="bao://');
});

it('refuses a variable set twice, which would leave the real value behind', function (): void {
    $bao = Bao::fake();
    config()->set('openbao.resolve_config.enabled', true);
    $env = commandEnvFile("MAIL_PASSWORD=null\nAPP_NAME=Shop\nMAIL_PASSWORD='real-password'\n");

    $this->artisan('bao:env:push', ['keys' => ['MAIL_PASSWORD'], '--file' => $env, '--path' => 'shop'])
        ->expectsOutputToContain('MAIL_PASSWORD is set 2 times')
        ->assertFailed();

    expect(file_get_contents($env))->toBe("MAIL_PASSWORD=null\nAPP_NAME=Shop\nMAIL_PASSWORD='real-password'\n");
    $bao->assertNothingWritten();
});
