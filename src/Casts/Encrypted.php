<?php

namespace LuchTech\OpenBao\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use LuchTech\OpenBao\Laravel\OpenBaoManager;
use LuchTech\OpenBao\Resources\Transit;
use SensitiveParameter;

/**
 * Store a column encrypted by OpenBao transit: the database only ever holds `vault:v1:...`,
 * and the key never leaves OpenBao.
 *
 *     protected $casts = ['card_number' => Encrypted::class.':payments'];
 *     // or another mount and connection: Encrypted::class.':payments,transit,ops'
 *
 * A value that is not ciphertext yet is returned as it is, so existing rows can be encrypted gradually.
 *
 * @implements CastsAttributes<string|null, string|int|float|null>
 */
final class Encrypted implements CastsAttributes
{
    public function __construct(
        private readonly string $key,
        private readonly string $mount = 'transit',
        private readonly ?string $connection = null,
    ) {}

    /**
     * The cast for a model attribute's cast string, or null when it is not this cast.
     */
    public static function fromCastString(string $cast): ?self
    {
        [$class, $arguments] = array_pad(explode(':', $cast, 2), 2, '');
        if ($class !== self::class || $arguments === '') {
            return null;
        }

        $parts = explode(',', $arguments);

        return new self($parts[0], $parts[1] ?? 'transit', $parts[2] ?? null);
    }

    public function key(): string
    {
        return $this->key;
    }

    /**
     * @internal
     */
    public function transit(): Transit
    {
        return app(OpenBaoManager::class)->connection($this->connection)->transit($this->mount);
    }

    /**
     * The cast string for a key, mount and connection.
     */
    public static function using(string $key, string $mount = 'transit', ?string $connection = null): string
    {
        return self::class.':'.implode(',', array_filter([$key, $mount, $connection], fn (?string $part): bool => $part !== null));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = is_scalar($value) ? (string) $value : '';

        return Transit::isCiphertext($value) ? $this->transit()->decrypt($this->key, $value) : $value;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, #[SensitiveParameter] mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->transit()->encrypt($this->key, (string) $value);
    }
}
