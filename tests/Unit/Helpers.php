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

function readSecretBody(array $values, int $version = 2): array
{
    return ['data' => [
        'data' => $values,
        'metadata' => ['created_time' => '2026-12-21T14:49:20.368146982Z', 'deletion_time' => '', 'destroyed' => false, 'version' => $version, 'custom_metadata' => null],
    ]];
}

function loginResponse(string $token = 'fresh-token', int $ttl = 60): MockResponse
{
    return MockResponse::make(['auth' => ['client_token' => $token, 'lease_duration' => $ttl, 'renewable' => true, 'policies' => ['default', 'app']]]);
}
