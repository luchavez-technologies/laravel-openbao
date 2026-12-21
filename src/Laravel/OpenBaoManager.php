<?php

namespace LuchTech\OpenBao\Laravel;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Encryption\StringEncrypter;
use InvalidArgumentException;
use LuchTech\OpenBao\Auth\AppRoleAuth;
use LuchTech\OpenBao\Auth\AuthMethod;
use LuchTech\OpenBao\Auth\JwtAuth;
use LuchTech\OpenBao\Auth\KubernetesAuth;
use LuchTech\OpenBao\Auth\TokenAuth;
use LuchTech\OpenBao\Auth\UserpassAuth;
use LuchTech\OpenBao\OpenBao;
use LuchTech\OpenBao\Testing\FakeOpenBao;

/**
 * Builds and keeps one client per connection in config/openbao.php. Behind the Bao facade.
 *
 * @mixin OpenBao
 */
class OpenBaoManager
{
    /** @var array<string, OpenBao> */
    private array $connections = [];

    private ?FakeOpenBao $fake = null;

    /** @var array<string, string> config key => bao:// reference replaced at boot */
    private array $resolvedReferences = [];

    /**
     * The cache and encrypter are only needed for logins, so a plain token works without an app key.
     *
     * @param  Closure(): CacheFactory  $cache
     * @param  Closure(): StringEncrypter  $encrypter
     */
    public function __construct(
        private readonly Config $config,
        private readonly Closure $cache,
        private readonly Closure $encrypter,
    ) {}

    public function connection(?string $name = null): OpenBao
    {
        if ($this->fake !== null) {
            return $this->fake;
        }

        $name ??= $this->defaultConnection();

        return $this->connections[$name] ??= $this->make($name);
    }

    /**
     * Swap every connection for an in-memory OpenBao, optionally seeded: ['secret' => ['app/db' => ['password' => 'x']]].
     *
     * @param  array<string, array<string, array<string, mixed>>>  $secrets
     */
    public function fake(array $secrets = []): FakeOpenBao
    {
        return $this->fake = FakeOpenBao::seeded($secrets);
    }

    /**
     * Forget a connection's client and cached login, so the next call logs in afresh.
     */
    public function purge(?string $name = null): void
    {
        $name ??= $this->defaultConnection();
        unset($this->connections[$name]);
        $this->tokenCache()->forget($this->cacheKey($name, $this->authMethod($name)));
    }

    public function defaultConnection(): string
    {
        $default = $this->config->get('openbao.default', 'default');

        return is_string($default) ? $default : 'default';
    }

    /**
     * @param  array<array-key, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->connection()->{$method}(...$arguments);
    }

    private function make(string $name): OpenBao
    {
        $settings = $this->settings($name);
        $verify = $settings['verify'] ?? true;

        $client = OpenBao::make(
            address: $this->string($settings, 'address') ?? throw new InvalidArgumentException("OpenBao connection '{$name}' has no address."),
            namespace: $this->string($settings, 'namespace'),
            connectTimeout: is_numeric($settings['connect_timeout'] ?? null) ? (float) $settings['connect_timeout'] : 5.0,
            requestTimeout: is_numeric($settings['timeout'] ?? null) ? (float) $settings['timeout'] : 15.0,
            verify: is_bool($verify) || is_string($verify) ? $verify : true,
        );

        $client = $client->usingKvMount($this->string($settings, 'kv_mount') ?? 'secret');

        $method = $this->authMethod($name);
        if ($method instanceof TokenAuth) {
            return $client->withToken($method->login($client)->value());
        }

        $key = $this->cacheKey($name, $method);
        $cache = $this->tokenCache();

        return $client
            ->withToken($cache->remember($key, fn () => $method->login($client)))
            ->refreshTokenUsing(fn (): string => $cache->fresh($key, fn () => $method->login($client)));
    }

    /**
     * @internal
     */
    public function rememberResolvedReference(string $configKey, string $reference): void
    {
        $this->resolvedReferences[$configKey] = $reference;
    }

    /**
     * @internal
     *
     * @return array<string, string>
     */
    public function resolvedReferences(): array
    {
        return $this->resolvedReferences;
    }

    /**
     * @internal
     */
    public function encryptedCache(string $area): EncryptedCache
    {
        $store = $this->config->get('openbao.cache.store');
        $prefix = $this->config->get('openbao.cache.prefix', 'openbao');

        return new EncryptedCache(
            ($this->cache)()->store(is_string($store) ? $store : null),
            ($this->encrypter)(),
            (is_string($prefix) ? $prefix : 'openbao').':'.$area,
        );
    }

    /**
     * @internal
     */
    public function refreshBefore(): int
    {
        $seconds = $this->config->get('openbao.cache.refresh_before', 60);

        return is_numeric($seconds) ? (int) $seconds : 60;
    }

    private function authMethod(string $name): AuthMethod
    {
        $auth = $this->settings($name)['auth'] ?? [];
        $auth = is_array($auth) ? $auth : [];
        $driver = $this->string($auth, 'driver') ?? 'token';
        $mount = $this->string($auth, 'mount');
        $need = fn (string $key): string => $this->string($auth, $key)
            ?? throw new InvalidArgumentException("OpenBao connection '{$name}' uses the {$driver} login but has no auth.{$key}.");

        return match ($driver) {
            'token' => new TokenAuth($need('token')),
            'approle' => new AppRoleAuth($need('role_id'), $need('secret_id'), $mount ?? 'approle'),
            'userpass' => new UserpassAuth($need('username'), $need('password'), $mount ?? 'userpass'),
            'kubernetes' => new KubernetesAuth($need('role'), $this->string($auth, 'jwt_path'), $mount ?? 'kubernetes'),
            'jwt' => new JwtAuth($need('role'), $this->string($auth, 'jwt'), $this->string($auth, 'jwt_path'), $mount ?? 'jwt'),
            default => throw new InvalidArgumentException("OpenBao connection '{$name}' has an unknown auth driver '{$driver}'. Use token, approle, kubernetes, jwt or userpass."),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function settings(string $name): array
    {
        $settings = $this->config->get("openbao.connections.{$name}");

        return is_array($settings) ? $settings : throw new InvalidArgumentException("OpenBao connection '{$name}' is not configured in config/openbao.php.");
    }

    private function cacheKey(string $name, AuthMethod $method): string
    {
        return $name.'|'.$this->string($this->settings($name), 'address').'|'.$this->string($this->settings($name), 'namespace').'|'.$method->identity();
    }

    private function tokenCache(): TokenCache
    {
        return new TokenCache($this->encryptedCache('token'), $this->refreshBefore());
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private function string(array $values, string $key): ?string
    {
        $value = $values[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
