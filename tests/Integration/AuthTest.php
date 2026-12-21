<?php

use Illuminate\Support\Facades\Http;
use LuchTech\OpenBao\Exceptions\AuthenticationException;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Laravel\OpenBaoManager;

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

it('logs in with a JWT read from a file, and again by itself once the token expires', function (): void {
    enableAuth('jwt', 'jwt');
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $public = openssl_pkey_get_details($key)['key'];
    rootApi()->post('auth/jwt/config', ['jwt_validation_pubkeys' => [$public]])->throw();
    rootApi()->post('auth/jwt/role/ci-jwt', [
        'role_type' => 'jwt', 'bound_audiences' => ['ci'], 'user_claim' => 'sub',
        'token_policies' => ['ci-app'], 'token_ttl' => '3s', 'token_max_ttl' => '3s',
    ])->throw();

    $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode(['sub' => 'ci', 'aud' => 'ci', 'iat' => time(), 'exp' => time() + 600]));
    openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256);
    $path = tempnam(sys_get_temp_dir(), 'jwt');
    file_put_contents($path, $unsigned.'.'.$b64($signature)."\n");

    config()->set('openbao.connections.default', [
        'address' => getenv('OPENBAO_ADDR'),
        'auth' => ['driver' => 'jwt', 'role' => 'ci-jwt', 'jwt_path' => $path],
    ]);

    Bao::put('ci/jwt', ['n' => '1']);
    sleep(4);

    expect(Bao::get('ci/jwt')->get('n'))->toBe('1')
        ->and(Bao::token()->lookup()->policies)->toContain('ci-app');
});

it('says clearly when the credentials are wrong', function (): void {
    enableAuth('userpass', 'userpass');
    config()->set('openbao.connections.default', [
        'address' => getenv('OPENBAO_ADDR'),
        'auth' => ['driver' => 'userpass', 'username' => 'ci-user', 'password' => 'wrong'],
    ]);

    Bao::kv()->get('ci/anything');
})->throws(AuthenticationException::class, 'Could not log in to OpenBao with userpass at auth/userpass: invalid username or password');
