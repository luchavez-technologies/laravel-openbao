<?php

namespace LuchTech\OpenBao;

use LuchTech\OpenBao\Exceptions\ConnectionException;
use LuchTech\OpenBao\Exceptions\ErrorMapper;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use LuchTech\OpenBao\Http\OpenBaoConnector;
use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Resources\KeyValue;
use LuchTech\OpenBao\Resources\Sys;
use LuchTech\OpenBao\Support\Payload;
use Saloon\Exceptions\Request\FatalRequestException;
use SensitiveParameter;

/**
 * A client for one OpenBao server. Works on its own, without Laravel.
 *
 *     $bao = OpenBao::make('https://bao.example.com', token: $token);
 *     $bao->kv()->put('myapp/stripe', ['secret' => $value]);
 *     $bao->kv()->get('myapp/stripe')->get('secret');
 */
class OpenBao
{
    final public function __construct(private readonly OpenBaoConnector $connector) {}

    public static function make(
        string $address,
        #[SensitiveParameter] ?string $token = null,
        ?string $namespace = null,
        float $connectTimeout = 5.0,
        float $requestTimeout = 15.0,
        bool|string $verify = true,
    ): static {
        return new static(new OpenBaoConnector($address, $token, $namespace, $connectTimeout, $requestTimeout, $verify));
    }

    public function kv(string $mount = 'secret'): KeyValue
    {
        return new KeyValue($this, $mount);
    }

    public function sys(): Sys
    {
        return new Sys($this);
    }

    public function withToken(#[SensitiveParameter] ?string $token): static
    {
        return new static($this->connector->withToken($token));
    }

    public function withNamespace(?string $namespace): static
    {
        return new static($this->connector->withNamespace($namespace));
    }

    public function connector(): OpenBaoConnector
    {
        return $this->connector;
    }

    /**
     * Send a request and return its JSON, or throw the matching OpenBaoException.
     *
     * @internal
     *
     * @throws OpenBaoException
     */
    public function send(OpenBaoRequest $request): Payload
    {
        $method = $request->getMethod()->value;
        $path = $request->describe();

        try {
            $response = $this->connector->send($request);
        } catch (FatalRequestException $e) {
            throw ConnectionException::unreachable($method, $path, $e->getMessage());
        }

        if ($response->failed()) {
            throw ErrorMapper::map($method, $path, $response->status(), ErrorMapper::errorsFrom($response->body()));
        }

        $body = $response->body();

        return Payload::of($body === '' ? [] : json_decode($body, true));
    }
}
