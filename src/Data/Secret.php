<?php

namespace LuchTech\OpenBao\Data;

use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * A key-value secret as read from OpenBao.
 *
 * The values stay wrapped: var_dump(), dd(), print_r() and json_encode() show the keys, never the values.
 * Serializing it (a cache, a queued job, the session) throws, so a secret can't land on disk by accident.
 */
final class Secret
{
    private SensitiveParameterValue $values;

    /**
     * @param  array<string, mixed>  $values
     */
    public function __construct(
        public readonly string $path,
        #[SensitiveParameter] array $values,
        public readonly SecretVersion $version,
    ) {
        $this->values = new SensitiveParameterValue($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->all()) ? $this->all()[$key] : $default;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_map(strval(...), array_keys($this->all()));
    }

    /**
     * Every value, unwrapped. Only call this where the values are meant to be seen.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        /** @var array<string, mixed> $values */
        $values = $this->values->getValue();

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'path' => $this->path,
            'version' => $this->version->version,
            'keys' => $this->keys(),
            'values' => '[redacted]',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException("Refusing to serialize the secret at '{$this->path}': it would write its values to disk. Store the path, and read it again when needed.");
    }
}
