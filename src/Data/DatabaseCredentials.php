<?php

namespace LuchTech\OpenBao\Data;

use DateTimeImmutable;
use LogicException;
use LuchTech\OpenBao\Support\Payload;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A database username and password from OpenBao.
 *
 * Static role: the same user, its password rotated on a schedule ($rotatedAt, $ttl until the next rotation).
 * Dynamic role: a new user made for you, dropped when its lease ($leaseId, $ttl) ends.
 */
final class DatabaseCredentials
{
    private SensitiveParameterValue $password;

    public function __construct(
        public readonly string $role,
        public readonly string $username,
        #[SensitiveParameter] string $password,
        public readonly int $ttl,
        public readonly ?string $leaseId = null,
        public readonly bool $renewable = false,
        public readonly ?DateTimeImmutable $rotatedAt = null,
    ) {
        $this->password = new SensitiveParameterValue($password);
    }

    public static function fromStatic(string $role, Payload $response): self
    {
        $data = $response->child('data');

        return new self($role, $data->string('username'), $data->string('password'), $data->int('ttl'), rotatedAt: $data->date('last_vault_rotation'));
    }

    public static function fromLease(string $role, Payload $response): self
    {
        $data = $response->child('data');

        return new self($role, $data->string('username'), $data->string('password'), $response->int('lease_duration'), $response->nullableString('lease_id'), $response->bool('renewable'));
    }

    public function password(): string
    {
        $value = $this->password->getValue();

        return is_string($value) ? $value : '';
    }

    public function isDynamic(): bool
    {
        return $this->leaseId !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['role' => $this->role, 'username' => $this->username, 'password' => '[redacted]', 'ttl' => $this->ttl, 'leaseId' => $this->leaseId];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException("Refusing to serialize the credentials for database role '{$this->role}': it would write the password to disk.");
    }
}
