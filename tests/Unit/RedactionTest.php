<?php

use LuchTech\OpenBao\Data\Secret;
use LuchTech\OpenBao\Data\SecretVersion;
use LuchTech\OpenBao\Http\OpenBaoConnector;
use LuchTech\OpenBao\Http\Requests\KeyValue\WriteSecret;
use LuchTech\OpenBao\OpenBao;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

function dumpedBySymfony(mixed $value): string
{
    return (string) (new CliDumper)->dump((new VarCloner)->cloneVar($value), true);
}

function capturedVarDump(mixed $value): string
{
    ob_start();
    var_dump($value);

    return (string) ob_get_clean();
}

it('never shows secret values when a secret is dumped or encoded', function (): void {
    $secret = new Secret('app/db', ['password' => 'hunter2-value'], new SecretVersion(1));

    foreach ([print_r($secret, true), capturedVarDump($secret), var_export($secret, true), dumpedBySymfony($secret), (string) json_encode($secret)] as $output) {
        expect($output)->not->toContain('hunter2-value');
    }

    expect(print_r($secret, true))->toContain('password')->toContain('[redacted]')
        ->and($secret->get('password'))->toBe('hunter2-value');
});

it('refuses to serialize a secret', function (): void {
    serialize(new Secret('app/db', ['password' => 'x'], new SecretVersion(1)));
})->throws(LogicException::class, "Refusing to serialize the secret at 'app/db'");

it('never shows the token when the client is dumped', function (): void {
    $bao = OpenBao::make('https://bao.example.com', token: 'root-token-value');

    foreach ([print_r($bao, true), capturedVarDump($bao), dumpedBySymfony($bao)] as $output) {
        expect($output)->not->toContain('root-token-value');
    }
});

it('keeps values out of stack traces', function (): void {
    $bao = OpenBao::make('https://bao.example.com', token: 'root-token-value');

    try {
        $bao->kv()->put('app/../escape', ['password' => 'trace-value']);
    } catch (InvalidArgumentException $e) {
        expect($e->getTraceAsString())->not->toContain('trace-value')->not->toContain('root-token-value');
    }

    expect(fn () => new WriteSecret('secret', 'a', ['k' => 'v']))->not->toThrow(Throwable::class);
});

it('keeps the token across withNamespace() and drops it with withToken(null)', function (): void {
    $connector = new OpenBaoConnector('https://bao.example.com', 'tok');

    expect($connector->withNamespace('team-a')->hasToken())->toBeTrue()
        ->and($connector->withToken(null)->hasToken())->toBeFalse()
        ->and($connector->hasToken())->toBeTrue();
});
