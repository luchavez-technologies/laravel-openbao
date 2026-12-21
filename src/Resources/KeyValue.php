<?php

namespace LuchTech\OpenBao\Resources;

use InvalidArgumentException;
use LuchTech\OpenBao\Data\Secret;
use LuchTech\OpenBao\Data\SecretMetadata;
use LuchTech\OpenBao\Data\SecretVersion;
use LuchTech\OpenBao\Exceptions\NotFoundException;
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
use LuchTech\OpenBao\OpenBao;
use SensitiveParameter;

/**
 * A key-value version 2 mount (`secret/` on a dev server).
 */
final class KeyValue
{
    public function __construct(
        private readonly OpenBao $client,
        public readonly string $mount = 'secret',
    ) {}

    /**
     * Read the latest version, or the one given.
     *
     * @throws NotFoundException when nothing is stored there, or that version is deleted or destroyed
     */
    public function get(string $path, ?int $version = null): Secret
    {
        $data = $this->client->send(new ReadSecret($this->mount, $path, $version))->child('data');

        return new Secret($path, $data->map('data'), SecretVersion::fromPayload($data->child('metadata')));
    }

    /**
     * Like get(), but null when nothing is stored there.
     */
    public function find(string $path, ?int $version = null): ?Secret
    {
        try {
            return $this->get($path, $version);
        } catch (NotFoundException) {
            return null;
        }
    }

    /**
     * Write a new version holding exactly these values.
     *
     * @param  array<string, mixed>  $values
     * @param  int|null  $cas  only write if the current version is this one (0: only if nothing exists yet)
     */
    public function put(string $path, #[SensitiveParameter] array $values, ?int $cas = null): SecretVersion
    {
        return SecretVersion::fromPayload($this->client->send(new WriteSecret($this->mount, $path, $values, $cas))->child('data'));
    }

    /**
     * Write a new version that changes only these keys and keeps the rest. A null value removes its key.
     *
     * @param  array<string, mixed>  $values
     */
    public function patch(string $path, #[SensitiveParameter] array $values): SecretVersion
    {
        return SecretVersion::fromPayload($this->client->send(new PatchSecret($this->mount, $path, $values))->child('data'));
    }

    /**
     * The names directly under a path. Folders end with "/". Empty when there's nothing there.
     *
     * @return list<string>
     */
    public function list(string $path = ''): array
    {
        try {
            return $this->client->send(new ListSecrets($this->mount, $path))->child('data')->strings('keys');
        } catch (NotFoundException) {
            return [];
        }
    }

    /**
     * Soft-delete: the latest version, or the versions given. undelete() brings them back.
     *
     * @param  list<int>  $versions
     */
    public function delete(string $path, array $versions = []): void
    {
        $this->client->send($versions === []
            ? new DeleteLatestVersion($this->mount, $path)
            : new DeleteVersions($this->mount, $path, $versions));
    }

    /**
     * @param  list<int>  $versions
     */
    public function undelete(string $path, array $versions): void
    {
        $this->client->send(new UndeleteVersions($this->mount, $path, self::versions($versions)));
    }

    /**
     * Permanently erase these versions' values. Their metadata stays. This cannot be undone.
     *
     * @param  list<int>  $versions
     */
    public function destroy(string $path, array $versions): void
    {
        $this->client->send(new DestroyVersions($this->mount, $path, self::versions($versions)));
    }

    public function metadata(string $path): SecretMetadata
    {
        return SecretMetadata::fromPayload($path, $this->client->send(new ReadMetadata($this->mount, $path))->child('data'));
    }

    /**
     * Permanently erase the secret: every version and its metadata. This cannot be undone.
     */
    public function purge(string $path): void
    {
        $this->client->send(new DeleteMetadata($this->mount, $path));
    }

    /**
     * @param  list<int>  $versions
     * @return list<int>
     */
    private static function versions(array $versions): array
    {
        if ($versions === []) {
            throw new InvalidArgumentException('Name at least one version.');
        }

        return $versions;
    }
}
