<?php

namespace LuchTech\OpenBao\Testing;

use Closure;
use LogicException;
use LuchTech\OpenBao\Exceptions\ErrorMapper;
use LuchTech\OpenBao\Http\OpenBaoConnector;
use LuchTech\OpenBao\Http\Requests\Auth\LookupSelf;
use LuchTech\OpenBao\Http\Requests\Database\GenerateCredentials;
use LuchTech\OpenBao\Http\Requests\Database\ReadStaticCredentials;
use LuchTech\OpenBao\Http\Requests\Database\RotateStaticRole;
use LuchTech\OpenBao\Http\Requests\KeyValue\DeleteLatestVersion;
use LuchTech\OpenBao\Http\Requests\KeyValue\DeleteMetadata;
use LuchTech\OpenBao\Http\Requests\KeyValue\DeleteVersions;
use LuchTech\OpenBao\Http\Requests\KeyValue\DestroyVersions;
use LuchTech\OpenBao\Http\Requests\KeyValue\ListSecrets;
use LuchTech\OpenBao\Http\Requests\KeyValue\PatchSecret;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadMetadata;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadSecret;
use LuchTech\OpenBao\Http\Requests\KeyValue\UndeleteVersions;
use LuchTech\OpenBao\Http\Requests\KeyValue\WriteSecret;
use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use LuchTech\OpenBao\Http\Requests\Raw\RawBodyRequest;
use LuchTech\OpenBao\Http\Requests\Raw\RawRequest;
use LuchTech\OpenBao\Http\Requests\Sys\Health;
use LuchTech\OpenBao\Http\Requests\Sys\RenewLease;
use LuchTech\OpenBao\Http\Requests\Sys\RevokeLease;
use LuchTech\OpenBao\Http\Requests\Sys\SealStatus;
use LuchTech\OpenBao\Http\Requests\Transit\CreateKey;
use LuchTech\OpenBao\Http\Requests\Transit\Decrypt;
use LuchTech\OpenBao\Http\Requests\Transit\Encrypt;
use LuchTech\OpenBao\Http\Requests\Transit\ReadKey;
use LuchTech\OpenBao\Http\Requests\Transit\Rewrap;
use LuchTech\OpenBao\Http\Requests\Transit\RotateKey;
use LuchTech\OpenBao\OpenBao;
use LuchTech\OpenBao\Support\Payload;
use LuchTech\OpenBao\Support\SecretPath;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * An in-memory OpenBao for tests. Key-value secrets behave like the real thing (versions,
 * check-and-set, soft delete, 404s); so do transit (reversible fake ciphertext, key versions),
 * database credentials (see withDatabaseRole()) and leases. Anything else can be answered with respond().
 *
 *     $bao = Bao::fake(['secret' => ['app/stripe' => ['key' => 'sk_test']]]);
 *     // ... run the code under test ...
 *     $bao->assertWritten('app/stripe', fn (array $values) => $values['key'] === 'sk_new');
 */
class FakeOpenBao extends OpenBao
{
    /**
     * mount => path => ['current' => int, 'versions' => [n => ['values' => array, 'deleted' => bool, 'destroyed' => bool]]]
     *
     * @var array<string, array<string, array{current: int, versions: array<int, array{values: array<string, mixed>, deleted: bool, destroyed: bool}>}>>
     */
    private array $store = [];

    /** @var array<string, int> transit key => latest version */
    private array $transitKeys = [];

    /** @var array<string, array{username: string, password: string, dynamic: bool}> */
    private array $databaseRoles = [];

    /** @var array<string, int> lease id => ttl */
    private array $leases = [];

    /** @var list<OpenBaoRequest> */
    private array $sent = [];

    /** @var array<class-string<OpenBaoRequest>, Closure(OpenBaoRequest): array<string, mixed>> */
    private array $responders = [];

    /** @var array<string, array<array-key, mixed>> "METHOD path" => answer, for request() */
    private array $rawAnswers = [];

    /**
     * @param  array<string, array<string, array<string, mixed>>>  $secrets  mount => path => values
     */
    public static function seeded(array $secrets = []): static
    {
        $fake = new static(new OpenBaoConnector('http://openbao.fake'));

        foreach ($secrets as $mount => $paths) {
            foreach ($paths as $path => $values) {
                $fake->write($mount, $path, $values);
            }
        }

        return $fake;
    }

    /**
     * Give a database role credentials. A static role returns them as they are (rotate() changes the
     * password); a dynamic role makes a new user, named after $username, with a 1-hour lease each time.
     */
    public function withDatabaseRole(string $role, string $username, string $password = 'fake-password', bool $dynamic = false, string $mount = 'database'): static
    {
        $this->databaseRoles[SecretPath::normalize($mount).'/'.$role] = ['username' => $username, 'password' => $password, 'dynamic' => $dynamic];

        return $this;
    }

    /**
     * Answer every request of this class with this payload (or what the closure returns for the request).
     *
     * @template T of OpenBaoRequest
     *
     * @param  class-string<T>  $request
     * @param  array<string, mixed>|Closure(T): array<string, mixed>  $payload
     */
    public function respond(string $request, array|Closure $payload): static
    {
        /** @var Closure(OpenBaoRequest): array<string, mixed> $responder */
        $responder = $payload instanceof Closure ? $payload : fn (): array => $payload;
        $this->responders[$request] = $responder;

        return $this;
    }

    /**
     * What request($method, $path) answers. Without one, it answers [] (no content).
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function respondTo(string $method, string $path, array $payload): static
    {
        $this->rawAnswers[self::rawKey($method, $path)] = $payload;

        return $this;
    }

    /**
     * @param  (Closure(array<array-key, mixed>|null): bool)|null  $check  receives the body, null when none was sent
     */
    public function assertRequested(string $method, string $path, ?Closure $check = null): void
    {
        $key = self::rawKey($method, $path);
        $matches = array_filter($this->sent, fn (OpenBaoRequest $r): bool => $r instanceof RawRequest
            && strtoupper($r->getMethod()->value).' '.$r->path === $key
            && ($check === null || $check($r instanceof RawBodyRequest ? $r->payload() : null)));

        PHPUnit::assertNotEmpty($matches, "Expected a request to {$key}.");
    }

    private static function rawKey(string $method, string $path): string
    {
        return strtoupper($method).' '.(new RawRequest($method, $path))->path;
    }

    public function withToken(?string $token): static
    {
        return $this;
    }

    /**
     * Changes this fake's default mount in place, so every write stays in the one store the assertions read.
     */
    public function usingKvMount(string $mount): static
    {
        $this->kvMount = $mount;

        return $this;
    }

    public function withNamespace(?string $namespace): static
    {
        return $this;
    }

    public function send(OpenBaoRequest $request): Payload
    {
        $this->sent[] = $request;

        foreach ($this->responders as $class => $responder) {
            if ($request instanceof $class) {
                return Payload::of($responder($request));
            }
        }

        return Payload::of(match (true) {
            $request instanceof ReadSecret => $this->read($request),
            $request instanceof WriteSecret => ['data' => $this->versionInfo($request->mount, $request->path, $this->write($request->mount, $request->path, $request->values(), $request->cas, $request))],
            $request instanceof PatchSecret => ['data' => $this->versionInfo($request->mount, $request->path, $this->patchSecret($request))],
            $request instanceof ListSecrets => $this->listSecrets($request),
            $request instanceof DeleteLatestVersion => $this->mark($request, $request->mount, $request->path, [$this->entry($request->mount, $request->path, $request)['current']], 'deleted', true),
            $request instanceof DeleteVersions => $this->mark($request, $request->mount, $request->path, $request->versions, 'deleted', true),
            $request instanceof UndeleteVersions => $this->mark($request, $request->mount, $request->path, $request->versions, 'deleted', false),
            $request instanceof DestroyVersions => $this->mark($request, $request->mount, $request->path, $request->versions, 'destroyed', true),
            $request instanceof ReadMetadata => $this->metadata($request),
            $request instanceof DeleteMetadata => $this->purgePath($request),
            $request instanceof Encrypt => ['data' => ['ciphertext' => $this->fakeEncrypt($request->mount, $request->key, $request->plaintext(), $request->context), 'key_version' => $this->transitVersion($request->mount, $request->key)]],
            $request instanceof Decrypt => ['data' => ['plaintext' => base64_encode($this->fakeDecrypt($request, $request->mount, $request->key, $request->ciphertext, $request->context))]],
            $request instanceof Rewrap => ['data' => ['ciphertext' => $this->fakeEncrypt($request->mount, $request->key, $this->fakeDecrypt($request, $request->mount, $request->key, $request->ciphertext, $request->context), $request->context)]],
            $request instanceof CreateKey => $this->createTransitKey($request->mount, $request->key),
            $request instanceof RotateKey => $this->rotateTransitKey($request),
            $request instanceof ReadKey => $this->readTransitKey($request),
            $request instanceof ReadStaticCredentials => $this->staticCredentials($request),
            $request instanceof RotateStaticRole => $this->rotateStaticRole($request),
            $request instanceof GenerateCredentials => $this->dynamicCredentials($request),
            $request instanceof RenewLease => $this->renewLease($request),
            $request instanceof RevokeLease => $this->revokeLease($request),
            $request instanceof LookupSelf => ['data' => ['display_name' => 'fake', 'policies' => ['default'], 'ttl' => 0, 'renewable' => false, 'expire_time' => null]],
            $request instanceof Health => ['initialized' => true, 'sealed' => false, 'standby' => false, 'version' => 'fake'],
            $request instanceof RawRequest => $this->rawAnswers[strtoupper($request->getMethod()->value).' '.$request->path] ?? [],
            $request instanceof SealStatus => ['type' => 'shamir', 'initialized' => true, 'sealed' => false, 't' => 1, 'n' => 1, 'progress' => 0, 'version' => 'fake'],
            default => throw new LogicException('FakeOpenBao has no answer for '.$request::class.'. Give it one with ->respond('.class_basename($request).'::class, [...]).'),
        });
    }

    public function assertRead(string $path, string $mount = 'secret'): void
    {
        PHPUnit::assertNotEmpty($this->sentFor(ReadSecret::class, $mount, $path), "Expected the secret at {$mount}/{$path} to be read.");
    }

    /**
     * @param  (Closure(array<string, mixed>): bool)|null  $check  receives the values written
     */
    public function assertWritten(string $path, ?Closure $check = null, string $mount = 'secret'): void
    {
        $writes = array_merge($this->sentFor(WriteSecret::class, $mount, $path), $this->sentFor(PatchSecret::class, $mount, $path));
        PHPUnit::assertNotEmpty($writes, "Expected a write to {$mount}/{$path}.");

        if ($check !== null) {
            $matches = array_filter($writes, fn (OpenBaoRequest $w): bool => ($w instanceof WriteSecret || $w instanceof PatchSecret) && $check($w->values()));
            PHPUnit::assertNotEmpty($matches, "A write to {$mount}/{$path} happened, but none matched the check.");
        }
    }

    public function assertNotWritten(string $path, string $mount = 'secret'): void
    {
        PHPUnit::assertEmpty(
            array_merge($this->sentFor(WriteSecret::class, $mount, $path), $this->sentFor(PatchSecret::class, $mount, $path)),
            "Expected no write to {$mount}/{$path}.",
        );
    }

    public function assertNothingWritten(): void
    {
        PHPUnit::assertEmpty(
            array_filter($this->sent, fn (OpenBaoRequest $r): bool => $r instanceof WriteSecret || $r instanceof PatchSecret),
            'Expected nothing to be written to OpenBao.',
        );
    }

    public function assertDeleted(string $path, string $mount = 'secret'): void
    {
        PHPUnit::assertNotEmpty(
            array_merge(
                $this->sentFor(DeleteLatestVersion::class, $mount, $path),
                $this->sentFor(DeleteVersions::class, $mount, $path),
                $this->sentFor(DestroyVersions::class, $mount, $path),
                $this->sentFor(DeleteMetadata::class, $mount, $path),
            ),
            "Expected the secret at {$mount}/{$path} to be deleted.",
        );
    }

    /**
     * @param  class-string<OpenBaoRequest>  $request
     * @param  (Closure(OpenBaoRequest): bool)|null  $check
     */
    public function assertSent(string $request, ?Closure $check = null): void
    {
        $matches = array_filter($this->sent, fn (OpenBaoRequest $r): bool => $r instanceof $request && ($check === null || $check($r)));
        PHPUnit::assertNotEmpty($matches, "Expected a {$request} to be sent.");
    }

    /**
     * @param  class-string<OpenBaoRequest>  $request
     * @param  (Closure(OpenBaoRequest): bool)|null  $check
     */
    public function assertNotSent(string $request, ?Closure $check = null): void
    {
        $matches = array_filter($this->sent, fn (OpenBaoRequest $r): bool => $r instanceof $request && ($check === null || $check($r)));
        PHPUnit::assertEmpty($matches, "Expected no {$request} to be sent.");
    }

    public function assertNothingSent(): void
    {
        PHPUnit::assertSame([], $this->sent, 'Expected no requests to OpenBao.');
    }

    /**
     * @return list<OpenBaoRequest>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * @param  class-string<OpenBaoRequest>  $class
     * @return list<OpenBaoRequest>
     */
    private function sentFor(string $class, string $mount, string $path): array
    {
        $mount = SecretPath::normalize($mount);
        $path = SecretPath::normalize($path);

        return array_values(array_filter($this->sent, fn (OpenBaoRequest $r): bool => $r instanceof $class
            && property_exists($r, 'mount') && property_exists($r, 'path')
            && is_string($r->mount) && is_string($r->path)
            && SecretPath::normalize($r->mount) === $mount && SecretPath::normalize($r->path) === $path));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function write(string $mount, string $path, array $values, ?int $cas = null, ?OpenBaoRequest $request = null): int
    {
        [$mount, $path] = [SecretPath::normalize($mount), SecretPath::normalize($path)];
        $current = $this->store[$mount][$path]['current'] ?? 0;

        if ($cas !== null && $cas !== $current) {
            throw ErrorMapper::map('POST', $request?->describe() ?? "{$mount}/data/{$path}", 400, ['check-and-set parameter did not match the current version']);
        }

        $versions = $this->store[$mount][$path]['versions'] ?? [];
        $versions[$current + 1] = ['values' => $values, 'deleted' => false, 'destroyed' => false];
        $this->store[$mount][$path] = ['current' => $current + 1, 'versions' => $versions];

        return $current + 1;
    }

    private function patchSecret(PatchSecret $request): int
    {
        $entry = $this->entry($request->mount, $request->path, $request);
        $latest = $entry['versions'][$entry['current']];
        if ($latest['deleted'] || $latest['destroyed']) {
            throw ErrorMapper::map('PATCH', $request->describe(), 404, []);
        }

        $values = array_filter(array_merge($latest['values'], $request->values()), fn (mixed $v): bool => $v !== null);

        return $this->write($request->mount, $request->path, $values);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(ReadSecret $request): array
    {
        $entry = $this->entry($request->mount, $request->path, $request);
        $number = $request->version ?? $entry['current'];
        $version = $entry['versions'][$number] ?? null;

        if ($version === null || $version['deleted'] || $version['destroyed']) {
            throw ErrorMapper::map('GET', $request->describe(), 404, []);
        }

        return ['data' => ['data' => $version['values'], 'metadata' => $this->versionInfo($request->mount, $request->path, $number)]];
    }

    /**
     * @return array<string, mixed>
     */
    private function listSecrets(ListSecrets $request): array
    {
        $prefix = SecretPath::normalize($request->path);
        $prefix = $prefix === '' ? '' : $prefix.'/';
        $keys = [];

        foreach (array_keys($this->store[SecretPath::normalize($request->mount)] ?? []) as $path) {
            if ($prefix !== '' && ! str_starts_with($path, $prefix)) {
                continue;
            }
            $rest = substr($path, strlen($prefix));
            $keys[str_contains($rest, '/') ? strstr($rest, '/', true).'/' : $rest] = true;
        }

        if ($keys === []) {
            throw ErrorMapper::map('GET', $request->describe(), 404, []);
        }

        $keys = array_keys($keys);
        sort($keys);

        return ['data' => ['keys' => $keys]];
    }

    /**
     * @param  list<int>  $versions
     * @return array<string, mixed>
     */
    private function mark(OpenBaoRequest $request, string $mount, string $path, array $versions, string $flag, bool $value): array
    {
        $this->entry($mount, $path, $request);
        [$mount, $path] = [SecretPath::normalize($mount), SecretPath::normalize($path)];

        foreach ($versions as $number) {
            if (isset($this->store[$mount][$path]['versions'][$number])) {
                $this->store[$mount][$path]['versions'][$number][$flag === 'destroyed' ? 'destroyed' : 'deleted'] = $value;
            }
        }

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(ReadMetadata $request): array
    {
        $entry = $this->entry($request->mount, $request->path, $request);
        $versions = [];
        foreach (array_keys($entry['versions']) as $number) {
            $versions[(string) $number] = $this->versionInfo($request->mount, $request->path, $number);
        }

        return ['data' => [
            'current_version' => $entry['current'],
            'oldest_version' => $entry['versions'] === [] ? 0 : min(array_keys($entry['versions'])),
            'max_versions' => 0,
            'cas_required' => false,
            'versions' => $versions,
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function purgePath(DeleteMetadata $request): array
    {
        unset($this->store[SecretPath::normalize($request->mount)][SecretPath::normalize($request->path)]);

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function versionInfo(string $mount, string $path, int $number): array
    {
        $version = $this->store[SecretPath::normalize($mount)][SecretPath::normalize($path)]['versions'][$number] ?? null;

        return [
            'version' => $number,
            'created_time' => '',
            'deletion_time' => ($version['deleted'] ?? false) ? '2000-01-01T00:00:00Z' : '',
            'destroyed' => $version['destroyed'] ?? false,
        ];
    }

    /**
     * @return array{current: int, versions: array<int, array{values: array<string, mixed>, deleted: bool, destroyed: bool}>}
     */
    private function entry(string $mount, string $path, OpenBaoRequest $request): array
    {
        return $this->store[SecretPath::normalize($mount)][SecretPath::normalize($path)]
            ?? throw ErrorMapper::map($request->getMethod()->value, $request->describe(), 404, []);
    }

    private function transitVersion(string $mount, string $key): int
    {
        return $this->transitKeys[SecretPath::normalize($mount).'/'.$key] ??= 1;
    }

    private function fakeEncrypt(string $mount, string $key, string $plaintext, ?string $context): string
    {
        $version = $this->transitVersion($mount, $key);

        return "vault:v{$version}:".base64_encode(json_encode([$key, $context, $plaintext], JSON_THROW_ON_ERROR));
    }

    private function fakeDecrypt(OpenBaoRequest $request, string $mount, string $key, string $ciphertext, ?string $context): string
    {
        $decoded = preg_match('/^vault:v(\d+):(.+)$/s', $ciphertext, $m) === 1 ? json_decode((string) base64_decode($m[2], true), true) : null;

        if (! is_array($decoded) || ($decoded[0] ?? null) !== $key || ($decoded[1] ?? null) !== $context || ! is_string($decoded[2] ?? null)
            || (int) $m[1] > ($this->transitKeys[SecretPath::normalize($mount).'/'.$key] ?? 0)) {
            throw ErrorMapper::map('POST', $request->describe(), 400, ['invalid ciphertext: not made by this key']);
        }

        return $decoded[2];
    }

    /**
     * @return array<string, mixed>
     */
    private function createTransitKey(string $mount, string $key): array
    {
        $this->transitVersion($mount, $key);

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function rotateTransitKey(RotateKey $request): array
    {
        $id = SecretPath::normalize($request->mount).'/'.$request->key;
        $this->transitKeys[$id] = ($this->transitKeys[$id] ?? throw ErrorMapper::map('POST', $request->describe(), 400, ['encryption key not found'])) + 1;

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function readTransitKey(ReadKey $request): array
    {
        $version = $this->transitKeys[SecretPath::normalize($request->mount).'/'.$request->key]
            ?? throw ErrorMapper::map('GET', $request->describe(), 404, []);

        return ['data' => ['type' => 'aes256-gcm96', 'latest_version' => $version, 'min_decryption_version' => 1, 'deletion_allowed' => false, 'exportable' => false]];
    }

    /**
     * @return array{username: string, password: string, dynamic: bool}
     */
    private function databaseRole(OpenBaoRequest $request, string $mount, string $role, bool $dynamic): array
    {
        $found = $this->databaseRoles[SecretPath::normalize($mount).'/'.$role] ?? null;

        if ($found === null || $found['dynamic'] !== $dynamic) {
            throw ErrorMapper::map($request->getMethod()->value, $request->describe(), 400, ["unknown role: {$role}"]);
        }

        return $found;
    }

    /**
     * @return array<string, mixed>
     */
    private function staticCredentials(ReadStaticCredentials $request): array
    {
        $role = $this->databaseRole($request, $request->mount, $request->role, false);

        return ['data' => ['username' => $role['username'], 'password' => $role['password'], 'ttl' => 3600, 'rotation_period' => 3600, 'last_vault_rotation' => gmdate('Y-m-d\TH:i:s\Z')]];
    }

    /**
     * @return array<string, mixed>
     */
    private function rotateStaticRole(RotateStaticRole $request): array
    {
        $this->databaseRole($request, $request->mount, $request->role, false);
        $this->databaseRoles[SecretPath::normalize($request->mount).'/'.$request->role]['password'] = bin2hex(random_bytes(12));

        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function dynamicCredentials(GenerateCredentials $request): array
    {
        $role = $this->databaseRole($request, $request->mount, $request->role, true);
        $leaseId = SecretPath::normalize($request->mount).'/creds/'.$request->role.'/'.bin2hex(random_bytes(8));
        $this->leases[$leaseId] = 3600;

        return ['lease_id' => $leaseId, 'lease_duration' => 3600, 'renewable' => true, 'data' => ['username' => $role['username'].'-'.substr(md5($leaseId), 0, 8), 'password' => bin2hex(random_bytes(12))]];
    }

    /**
     * @return array<string, mixed>
     */
    private function renewLease(RenewLease $request): array
    {
        if (! isset($this->leases[$request->leaseId])) {
            throw ErrorMapper::map('PUT', $request->describe(), 400, ['lease not found']);
        }

        $this->leases[$request->leaseId] = $request->increment ?? $this->leases[$request->leaseId];

        return ['lease_id' => $request->leaseId, 'lease_duration' => $this->leases[$request->leaseId], 'renewable' => true];
    }

    /**
     * @return array<string, mixed>
     */
    private function revokeLease(RevokeLease $request): array
    {
        unset($this->leases[$request->leaseId]);

        return [];
    }
}
