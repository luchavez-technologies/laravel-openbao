<?php

use LuchTech\OpenBao\Http\Requests\Sys\Health;
use LuchTech\OpenBao\Http\Requests\Sys\SealStatus;
use Saloon\Http\Faking\MockResponse;

it('reports a sealed server as data, not an error', function (): void {
    $bao = mockedBao([Health::class => MockResponse::make(['initialized' => true, 'sealed' => true, 'standby' => true, 'version' => '2.7.4'])], $mock);

    $health = $bao->sys()->health();

    expect($health->sealed)->toBeTrue()
        ->and($health->isReady())->toBeFalse()
        ->and($health->version)->toBe('2.7.4')
        ->and(sentWith($mock)->query()->all())->toMatchArray(['sealedcode' => '200', 'uninitcode' => '200', 'standbycode' => '200']);
});

it('reads the seal status', function (): void {
    $bao = mockedBao([SealStatus::class => MockResponse::make(['type' => 'shamir', 'initialized' => true, 'sealed' => false, 't' => 3, 'n' => 5, 'progress' => 0, 'version' => '2.7.4'])]);

    $status = $bao->sys()->sealStatus();

    expect([$status->type, $status->threshold, $status->shares, $status->sealed])->toBe(['shamir', 3, 5, false]);
});
