<?php

namespace LuchTech\OpenBao\Auth;

use LuchTech\OpenBao\Support\Payload;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A token from a login, and how long OpenBao will honour it.
 */
final class AuthToken
{
    private SensitiveParameterValue $token;

    /**
     * @param  int  $ttl  seconds; 0 means it never expires (a root or periodic token)
     * @param  list<string>  $policies
     */
    public function __construct(
        #[SensitiveParameter] string $token,
        public readonly int $ttl = 0,
        public readonly bool $renewable = false,
        public readonly array $policies = [],
    ) {
        $this->token = new SensitiveParameterValue($token);
    }

    public static function fromLogin(Payload $response): self
    {
        $auth = $response->child('auth');

        return new self($auth->string('client_token'), $auth->int('lease_duration'), $auth->bool('renewable'), $auth->strings('policies'));
    }

    public function value(): string
    {
        $value = $this->token->getValue();

        return is_string($value) ? $value : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['token' => '[redacted]', 'ttl' => $this->ttl, 'renewable' => $this->renewable, 'policies' => $this->policies];
    }
}
