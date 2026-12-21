<?php

namespace LuchTech\OpenBao\Support;

use Dotenv\Dotenv;
use RuntimeException;

/**
 * Reads and rewrites single-line KEY=value entries in a .env file, keeping every other line,
 * comment and blank line exactly as it was.
 *
 * @internal
 */
final class EnvFile
{
    /** @var array<int, string> */
    private array $lines;

    public function __construct(public readonly string $path)
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("There is no readable environment file at {$path}.");
        }

        $this->lines = explode("\n", (string) file_get_contents($path));
    }

    /**
     * Every variable, with quotes and escapes resolved the way Laravel reads them.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];
        foreach (Dotenv::parse(implode("\n", $this->lines)) as $key => $value) {
            $values[$key] = (string) $value;
        }

        return $values;
    }

    public function has(string $key): bool
    {
        return $this->lineOf($key) !== null;
    }

    /**
     * How many lines set this variable. Laravel uses the last one.
     */
    public function occurrences(string $key): int
    {
        return count(array_filter($this->lines, fn (string $line): bool => $this->defines($line, $key)));
    }

    public function get(string $key): ?string
    {
        return $this->values()[$key] ?? null;
    }

    /**
     * Replace a variable's value on its own line.
     */
    public function set(string $key, string $value): void
    {
        $index = $this->lineOf($key) ?? throw new RuntimeException("{$key} is not in {$this->path}.");

        if ($this->occurrences($key) > 1) {
            throw new RuntimeException("{$key} is set {$this->occurrences($key)} times in {$this->path}; Laravel uses the last one. Remove the others first.");
        }

        if (! $this->isSingleLine($index)) {
            throw new RuntimeException("{$key} spans several lines in {$this->path}; edit it by hand.");
        }

        $this->lines[$index] = $key.'='.self::quote($value);
    }

    public function save(): void
    {
        file_put_contents($this->path, implode("\n", $this->lines));
    }

    public static function quote(string $value): string
    {
        if ($value !== '' && preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $value) === 1 && ! str_contains($value, '#')) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$', "\n"], ['\\\\', '\\"', '\\$', '\\n'], $value).'"';
    }

    private function lineOf(string $key): ?int
    {
        foreach ($this->lines as $index => $line) {
            if ($this->defines($line, $key)) {
                return $index;
            }
        }

        return null;
    }

    private function defines(string $line, string $key): bool
    {
        return preg_match('/^\s*(export\s+)?'.preg_quote($key, '/').'\s*=/', $line) === 1;
    }

    private function isSingleLine(int $index): bool
    {
        $value = trim((string) preg_replace('/^[^=]*=/', '', $this->lines[$index]));
        foreach (['"', "'"] as $quote) {
            if (str_starts_with($value, $quote)) {
                return preg_match('/^'.$quote.'(?:\\\\.|[^'.$quote.'\\\\])*'.$quote.'\s*(#.*)?$/', $value) === 1;
            }
        }

        return true;
    }
}
