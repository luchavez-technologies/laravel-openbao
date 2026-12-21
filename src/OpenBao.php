<?php

namespace LuchTech\OpenBao;

use Closure;
use LuchTech\OpenBao\Auth\AuthMethod;
use LuchTech\OpenBao\Data\Secret;
use LuchTech\OpenBao\Data\SecretVersion;
use LuchTech\OpenBao\Exceptions\ConnectionException;
use LuchTech\OpenBao\Exceptions\ErrorMapper;
use LuchTech\OpenBao\Exceptions\NotFoundException;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\Http\OpenBaoConnector;
use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Http\Requests\Raw\RawBodyRequest;
use LuchTech\OpenBao\Http\Requests\Raw\RawRequest;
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
 *     $bao->put('myapp/stripe', ['secret' => $value]);
 *     $bao->get('myapp/stripe')->get('secret');
 *
 * get(), find(), put(), patch(), list() and delete() use the default key-value mount;
 * kv('other') reaches another one.
 */
class OpenBao
{
    /**
     * Called once when OpenBao refuses the token, to get a fresh one (a login). Null: no retry.
     *
     * @var (Closure(): string)|null
     */
    private ?Closure $tokenRefresher = null;

    protected string $kvMount = 'secret';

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

    /**
     * A key-value mount: the default one, or another by name.
     */
    public function kv(?string $mount = null): KeyValue
    {
        return new KeyValue($this, $mount ?? $this->kvMount);
    }

    /**
     * Use another key-value mount for get(), put() and the rest (the default is `secret`).
     */
    public function usingKvMount(string $mount): static
    {
        $client = clone $this;
        $client->kvMount = $mount;

        return $client;
    }

    /**
     * Read a secret from the default key-value mount.
     *
     * @throws NotFoundException when nothing is stored there
     */
    public function get(string $path, ?int $version = null): Secret
    {
        return $this->kv()->get($path, $version);
    }

    /**
     * Like get(), but null when nothing is stored there.
     */
    public function find(string $path, ?int $version = null): ?Secret
    {
        return $this->kv()->find($path, $version);
    }

    /**
     * Write a new version holding exactly these values.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(string $path, #[SensitiveParameter] array $values, ?int $cas = null): SecretVersion
    {
        return $this->kv()->put($path, $values, $cas);
    }

    /**
     * Change some keys and keep the others.
     *
     * @param  array<string, mixed>  $values
     */
    public function patch(string $path, #[SensitiveParameter] array $values): SecretVersion
    {
        return $this->kv()->patch($path, $values);
    }

    /**
     * The names under a path; folders end in `/`.
     *
     * @return list<string>
     */
    public function list(string $path = ''): array
    {
        return $this->kv()->list($path);
    }

    /**
     * Delete the latest version, or the ones given. Undoable with kv()->undelete().
     *
     * @param  list<int>  $versions
     */
    public function delete(string $path, array $versions = []): void
    {
        $this->kv()->delete($path, $versions);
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

    /**
     * Calls any endpoint, for the ones this client has no method for yet: mounts, policies, auth roles and
     * the like. The path is relative to /v1. Returns the decoded JSON, or [] when OpenBao answers with no
     * content. Failures throw the same exceptions as every other call.
     *
     * @param  array<array-key, mixed>|null  $body  null sends no body; [] sends {}
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, #[SensitiveParameter] ?array $body = null): array
    {
        return $this->send($body === null ? new RawRequest($method, $path) : new RawBodyRequest($method, $path, $body))->all();
    }

    /**
     * The same client with another token. It does not log in again by itself: that belongs to the login.
     */
    public function withToken(#[SensitiveParameter] ?string $token): static
    {
        return (new static($this->connector->withToken($token)))->usingKvMount($this->kvMount);
    }

    public function withNamespace(?string $namespace): static
    {
        return (new static($this->connector->withNamespace($namespace)))->usingKvMount($this->kvMount);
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
