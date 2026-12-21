<?php

namespace LuchTech\OpenBao\Http;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\HasTimeout;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The HTTP connection to one OpenBao server.
 *
 * The token is kept wrapped so it never shows up in var_dump(), dd() or a stack trace.
 * OpenBao takes it only in the `X-Vault-Token` header: `X-Bao-Token` is rejected with 403.
 */
class OpenBaoConnector extends Connector
{
    use AcceptsJson;
    use HasTimeout;

    private ?SensitiveParameterValue $token;

    /**
     * @param  bool|string  $verify  true, false, or the path to a CA bundle that signed the server's certificate
     */
    final public function __construct(
        public readonly string $address,
        #[SensitiveParameter] ?string $token = null,
        public readonly ?string $namespace = null,
        protected float $connectTimeout = 5.0,
        protected float $requestTimeout = 15.0,
        public readonly bool|string $verify = true,
    ) {
        $this->token = $token === null || $token === '' ? null : new SensitiveParameterValue($token);
    }

    public function resolveBaseUrl(): string
    {
        return rtrim($this->address, '/').'/v1';
    }

    public function withToken(#[SensitiveParameter] ?string $token): static
    {
        $clone = clone $this;
        $clone->token = $token === null || $token === '' ? null : new SensitiveParameterValue($token);

        // Saloon builds the headers once and a clone shares that store: drop it, or the old token is sent.
        unset($clone->headers);

        return $clone;
    }

    public function withNamespace(?string $namespace): static
    {
        $connector = new static($this->address, $this->tokenValue(), $namespace, $this->connectTimeout, $this->requestTimeout, $this->verify);

        // A test's mock client stays attached, as it does through withToken().
        $mock = $this->getMockClient();

        return $mock === null ? $connector : $connector->withMockClient($mock);
    }

    public function hasToken(): bool
    {
        return $this->token !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function defaultHeaders(): array
    {
        return array_filter([
            'X-Vault-Token' => $this->tokenValue(),
            'X-Vault-Namespace' => $this->namespace !== null && $this->namespace !== '' ? trim($this->namespace, '/') : null,
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return ['verify' => $this->verify];
    }

    private function tokenValue(): ?string
    {
        $value = $this->token?->getValue();

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'address' => $this->address,
            'namespace' => $this->namespace,
            'token' => $this->token === null ? null : '[redacted]',
        ];
    }
}
