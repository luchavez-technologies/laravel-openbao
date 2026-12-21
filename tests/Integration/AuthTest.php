<?php

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use LuchTech\OpenBao\Exceptions\AuthenticationException;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Laravel\OpenBaoManager;

function rootApi(): PendingRequest
{
    return Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')
        ->withHeaders(['X-Vault-Token' => (string) getenv('OPENBAO_TOKEN')]);
}

/**
 * Enable an auth method once per server, with a policy that may read and write secret/ci/*.
 */
function enableAuth(string $type, string $mount): void
{
    rootApi()->put('sys/policies/acl/ci-app', ['policy' => 'path "secret/data/ci/*" { capabilities = ["create", "read", "update"] }'])->throw();

    if (! array_key_exists("{$mount}/", rootApi()->get('sys/auth')->json('data') ?? [])) {
        rootApi()->post("sys/auth/{$mount}", ['type' => $type])->throw();
    }
}

beforeEach(function (): void {
    if (! getenv('OPENBAO_ADDR')) {
        $this->markTestSkipped('Set OPENBAO_ADDR and OPENBAO_TOKEN to run against a real OpenBao server.');
    }
});

it('logs in with AppRole from config and reads with the role\'s policy', function (): void {
    enableAuth('approle', 'approle');
    rootApi()->post('auth/approle/role/ci-app', ['token_policies' => ['ci-app'], 'token_ttl' => '120s'])->throw();
    $roleId = rootApi()->get('auth/approle/role/ci-app/role-id')->throw()->json('data.role_id');
    $secretId = rootApi()->post('auth/approle/role/ci-app/secret-id', ['metadata' => '{}'])->throw()->json('data.secret_id');

    config()->set('openbao.connections.default', [
        'address' => getenv('OPENBAO_ADDR'),
        'auth' => ['driver' => 'approle', 'role_id' => $roleId, 'secret_id' => $secretId],
    ]);

    Bao::kv()->put('ci/approle', ['ok' => 'yes']);
    expect(Bao::kv()->get('ci/approle')->get('ok'))->toBe('yes');
});

it('logs in with userpass, and again by itself after the token is revoked', function (): void {
    enableAuth('userpass', 'userpass');
    rootApi()->post('auth/userpass/users/ci-user', ['password' => 'ci-password', 'token_policies' => ['ci-app']])->throw();

    config()->set('openbao.connections.default', [
        'address' => getenv('OPENBAO_ADDR'),
        'auth' => ['driver' => 'userpass', 'username' => 'ci-user', 'password' => 'ci-password'],
    ]);

    Bao::kv()->put('ci/userpass', ['n' => '1']);

    // Revoke the cached token behind the client's back, as an operator or a TTL would.
    $token = (fn () => $this->connector)->call(app(OpenBaoManager::class)->connection());
    $header = $token->headers()->get('X-Vault-Token');
    Http::baseUrl(rtrim((string) getenv('OPENBAO_ADDR'), '/').'/v1')->withHeaders(['X-Vault-Token' => $header])->withBody('{}', 'application/json')->post('auth/token/revoke-self')->throw();

    expect(Bao::kv()->get('ci/userpass')->get('n'))->toBe('1');
});

it('says clearly when the credentials are wrong', function (): void {
    enableAuth('userpass', 'userpass');
    config()->set('openbao.connections.default', [
        'address' => getenv('OPENBAO_ADDR'),
        'auth' => ['driver' => 'userpass', 'username' => 'ci-user', 'password' => 'wrong'],
    ]);

    Bao::kv()->get('ci/anything');
})->throws(AuthenticationException::class, 'Could not log in to OpenBao with userpass at auth/userpass: invalid username or password');
