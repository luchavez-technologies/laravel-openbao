<?php

use LuchTech\OpenBao\Http\OpenBaoConnector;
use LuchTech\OpenBao\OpenBao;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * @param  array<string, MockResponse|callable>  $responses
 */
function mockedBao(array $responses, ?MockClient &$mock = null, ?string $namespace = null): OpenBao
{
    $mock = new MockClient($responses);

    return new OpenBao((new OpenBaoConnector('https://bao.example.com', 'unit-test-token', $namespace))->withMockClient($mock));
}

function sentWith(MockClient $mock): PendingRequest
{
    $last = $mock->getLastPendingRequest();
    expect($last)->not->toBeNull();

    return $last;
}
