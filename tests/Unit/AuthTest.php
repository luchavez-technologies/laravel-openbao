<?php

use LuchTech\OpenBao\Auth\AppRoleAuth;
use LuchTech\OpenBao\Auth\JwtAuth;
use LuchTech\OpenBao\Auth\KubernetesAuth;
use LuchTech\OpenBao\Auth\UserpassAuth;
use LuchTech\OpenBao\Exceptions\AuthenticationException;
use LuchTech\OpenBao\Exceptions\PermissionDeniedException;
use LuchTech\OpenBao\Http\Requests\Auth\Login;
use LuchTech\OpenBao\Http\Requests\KeyValue\ReadSecret;
use Saloon\Http\Faking\MockResponse;

it('logs in with AppRole without sending a token', function (): void {
    $bao = mockedBao([Login::class => loginResponse()], $mock);

    $token = (new AppRoleAuth('role-1', 'secret-1'))->login($bao);

    $sent = sentWith($mock);
    expect($token->value())->toBe('fresh-token')
        ->and($token->ttl)->toBe(60)
        ->and($token->policies)->toBe(['default', 'app'])
        ->and($sent->getUrl())->toBe('https://bao.example.com/v1/auth/approle/login')
        ->and($sent->headers()->get('X-Vault-Token'))->toBeNull()
        ->and($sent->body()?->all())->toBe(['role_id' => 'role-1', 'secret_id' => 'secret-1']);
});

it('logs in with userpass at the user path, on a custom mount', function (): void {
    $bao = mockedBao([Login::class => loginResponse()], $mock);

    (new UserpassAuth('alice', 'pw', mount: 'people'))->login($bao);

    expect(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/auth/people/login/alice')
        ->and(sentWith($mock)->body()?->all())->toBe(['password' => 'pw']);
});

it('reads the token again after Kubernetes swaps it for a new one', function (): void {
    // Kubernetes keeps the token behind two links, token -> ..data/token and ..data -> a dated folder.
    // To renew it, it points ..data at a new folder and deletes the old one. That happens outside this
    // process, so it is done through the shell here: PHP forgets a path it changes itself.
    $dir = sys_get_temp_dir().'/bao-sa-'.bin2hex(random_bytes(4));
    $quoted = escapeshellarg($dir);
    exec("mkdir -p {$quoted}/..first && printf jwt-one > {$quoted}/..first/token && ln -s ..first {$quoted}/..data && ln -s ..data/token {$quoted}/token");
    $bao = mockedBao([Login::class => loginResponse()], $mock);
    $auth = new KubernetesAuth('web', jwtPath: "{$dir}/token");

    $auth->login($bao);
    expect(sentWith($mock)->body()?->all())->toBe(['role' => 'web', 'jwt' => 'jwt-one']);

    exec("mkdir {$quoted}/..second && printf jwt-two > {$quoted}/..second/token && ln -sfn ..second {$quoted}/..data && rm -rf {$quoted}/..first");

    $auth->login($bao);
    expect(sentWith($mock)->body()?->all())->toBe(['role' => 'web', 'jwt' => 'jwt-two']);

    exec("rm -rf {$quoted}");
})->skipOnWindows();

it('logs in from Kubernetes by reading the ServiceAccount token file each time', function (): void {
    $file = (string) tempnam(sys_get_temp_dir(), 'bao-jwt-');
    file_put_contents($file, "jwt-one\n");
    $bao = mockedBao([Login::class => loginResponse()], $mock);
    $auth = new KubernetesAuth('web', jwtPath: $file);

    $auth->login($bao);
    expect(sentWith($mock)->body()?->all())->toBe(['role' => 'web', 'jwt' => 'jwt-one'])
        ->and(sentWith($mock)->getUrl())->toBe('https://bao.example.com/v1/auth/kubernetes/login');

    file_put_contents($file, 'jwt-two');
    $auth->login($bao);
    expect(sentWith($mock)->body()?->all())->toBe(['role' => 'web', 'jwt' => 'jwt-two'])
        ->and($auth->identity())->toBe('Kubernetes:kubernetes:web');

    unlink($file);
});

it('explains a missing JWT instead of sending an empty one', function (): void {
    (new JwtAuth('ci', jwtPath: '/nonexistent/token'))->login(mockedBao([]));
})->throws(AuthenticationException::class, "No JWT to log in to OpenBao with: pass one, or a readable file (looked at '/nonexistent/token').");

it('turns a refused login into an AuthenticationException', function (): void {
    (new AppRoleAuth('role-1', 'wrong'))->login(mockedBao([Login::class => MockResponse::make(['errors' => ['invalid role or secret ID']], 400)]));
})->throws(AuthenticationException::class, 'Could not log in to OpenBao with AppRole at auth/approle: invalid role or secret ID');

it('logs in again once when the token is refused, then retries', function (): void {
    $bao = mockedBao([
        MockResponse::make(['errors' => ['permission denied']], 403),
        MockResponse::make(readSecretBody(['k' => 'v'])),
    ], $mock);
    $calls = 0;

    $value = $bao->refreshTokenUsing(function () use (&$calls): string {
        $calls++;

        return 'renewed-token';
    })->kv()->get('app/db')->get('k');

    expect($value)->toBe('v')
        ->and($calls)->toBe(1)
        ->and(sentWith($mock)->headers()->get('X-Vault-Token'))->toBe('renewed-token');
});

it('gives up after one fresh token is also refused', function (): void {
    $bao = mockedBao([
        MockResponse::make(['errors' => ['permission denied']], 403),
        MockResponse::make(['errors' => ['permission denied']], 403),
    ]);
    $calls = 0;

    try {
        $bao->refreshTokenUsing(function () use (&$calls): string {
            $calls++;

            return 'still-wrong';
        })->kv()->get('app/db');
    } finally {
        expect($calls)->toBe(1);
    }
})->throws(PermissionDeniedException::class);

it('authenticate() logs in now and keeps the method for later', function (): void {
    $bao = mockedBao([
        loginResponse('first'),
        MockResponse::make(['errors' => ['permission denied']], 403),
        loginResponse('second'),
        MockResponse::make(readSecretBody(['k' => 'v'])),
    ], $mock);

    $client = $bao->authenticate(new AppRoleAuth('r', 's'));

    expect($client->kv()->get('app/db')->get('k'))->toBe('v')
        ->and(sentWith($mock)->headers()->get('X-Vault-Token'))->toBe('second');
    $mock->assertSentCount(2, Login::class);
    $mock->assertSentCount(2, ReadSecret::class);
});
