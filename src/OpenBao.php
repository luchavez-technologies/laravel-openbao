<?php

namespace LuchTech\OpenBao;

use Closure;
use LuchTech\OpenBao\Auth\AuthMethod;
use LuchTech\OpenBao\Exceptions\ConnectionException;
use LuchTech\OpenBao\Exceptions\ErrorMapper;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\Http\OpenBaoConnector;
use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Resources\Database;
use LuchTech\OpenBao\Resources\KeyValue;
use LuchTech\OpenBao\Resources\Sys;
use LuchTech\OpenBao\Resources\Token;
use LuchTech\OpenBao\Resources\Transit;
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
    /**
     * Called once when OpenBao refuses the token, to get a fresh one (a login). Null: no retry.
     *
     * @var (Closure(): string)|null
     */
    private ?Closure $tokenRefresher = null;

    final public function __construct(private OpenBaoConnector $connector) {}

    /**
     * Log in with an auth method now, and log in again by itself whenever the token stops working.
     */
    public function authenticate(AuthMethod $method): static
    {
        $client = $this->withToken($method->login($this)->value());

        return $client->refreshTokenUsing(fn (): string => $method->login($this)->value());
    }

    /**
     * When OpenBao answers 403, call this once for a new token and retry the request with it.
     *
     * @param  Closure(): string  $refresher
     */
    public function refreshTokenUsing(Closure $refresher): static
    {
        $client = clone $this;
        $client->tokenRefresher = $refresher;

        return $client;
    }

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

    public function database(string $mount = 'database'): Database
    {
        return new Database($this, $mount);
    }

    public function transit(string $mount = 'transit'): Transit
    {
        return new Transit($this, $mount);
    }

    public function token(): Token
    {
        return new Token($this);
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
        try {
            return $this->sendOnce($request);
        } catch (PermissionDeniedException $denied) {
            if ($this->tokenRefresher === null) {
                throw $denied;
            }

            // The token may have expired or been revoked: get a new one once. A second refusal is real.
            $this->connector = $this->connector->withToken(($this->tokenRefresher)());

            return $this->sendOnce($request);
        }
    }

    private function sendOnce(OpenBaoRequest $request): Payload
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
