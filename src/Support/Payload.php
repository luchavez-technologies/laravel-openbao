<?php

namespace LuchTech\OpenBao\Support;

/**
 * Typed reads from decoded JSON, so a missing or odd field becomes a safe default instead of a TypeError.
 */
final class Payload
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public function __construct(private readonly array $data) {}

    /**
     * @param  array<array-key, mixed>|mixed  $data
     */
    public static function of(mixed $data): self
    {
        return new self(is_array($data) ? $data : []);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    public function child(string $key): self
    {
        return self::of($this->data[$key] ?? null);
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->data[$key] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    public function nullableString(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->data[$key] ?? null;

        return is_int($value) ? $value : (is_numeric($value) ? (int) $value : $default);
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->data[$key] ?? null;

        return is_bool($value) ? $value : $default;
    }

    /**
     * OpenBao sends nanoseconds and uses "" (or a zero date) for "never": both become null.
     */
    public function date(string $key): ?\DateTimeImmutable
    {
        $value = $this->data[$key] ?? null;
        if (! is_string($value) || $value === '' || str_starts_with($value, '0001-01-01')) {
            return null;
        }

        $value = (string) preg_replace('/\.(\d{6})\d+/', '.$1', $value);

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function map(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (! is_array($value)) {
            return [];
        }

        $map = [];
        foreach ($value as $k => $v) {
            $map[(string) $k] = $v;
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    public function strings(string $key): array
    {
        $value = $this->data[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
