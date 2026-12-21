<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LuchTech\OpenBao\Casts\Encrypted;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Http\Requests\Auth\LookupSelf;
use LuchTech\OpenBao\Http\Requests\Database\RotateStaticRole;
use LuchTech\OpenBao\Laravel\DatabaseCredentialResolver;
use LuchTech\OpenBao\Laravel\OpenBaoManager;

class CommandCustomer extends Model
{
    protected $table = 'command_customers';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['card' => Encrypted::using('cards'), 'name' => 'string'];
    }
}

function commandCustomers(): void
{
    config()->set('database.default', 'testing');
    config()->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:']);
    Schema::create('command_customers', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->text('card')->nullable();
    });
}

it('shows status, and warns about a root token', function (): void {
    Bao::fake()->respond(LookupSelf::class, ['data' => ['display_name' => 'root', 'policies' => ['root'], 'ttl' => 0]]);

    $this->artisan('bao:status')
        ->expectsOutputToContain('root token')
        ->assertSuccessful();
});

it('checks references and database connections, and fails a deploy on a broken one', function (): void {
    Bao::fake(['secret' => ['shop' => ['STRIPE' => 'sk']]])->withDatabaseRole('app', 'app_user');
    config()->set('services.stripe.secret', 'bao://secret/shop#STRIPE');
    config()->set('services.mail.password', 'bao://secret/shop#MISSING');
    config()->set('database.connections.bao-sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'openbao' => ['role' => 'app']]);

    $this->artisan('bao:check')
        ->expectsOutputToContain("that secret has no key 'MISSING'")
        ->expectsOutputToContain('1 check(s) failed')
        ->assertFailed();

    config()->set('services.mail.password', 'bao://secret/shop#STRIPE');
    $this->artisan('bao:check')->assertSuccessful();
});

it('rotates a static role and reconnects', function (): void {
    $bao = Bao::fake()->withDatabaseRole('app', 'app_user', 'first');
    config()->set('database.connections.bao-sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'openbao' => ['role' => 'app']]);

    $this->artisan('bao:db:rotate', ['connection' => 'bao-sqlite', '--force' => true])
        ->expectsOutputToContain("Rotated 'app'")
        ->assertSuccessful();

    $bao->assertSent(RotateStaticRole::class, fn ($r) => $r->role === 'app');
});

it('will not rotate without asking, or a connection OpenBao does not manage', function (): void {
    $bao = Bao::fake()->withDatabaseRole('app', 'app_user');
    config()->set('database.connections.bao-sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'openbao' => ['role' => 'app']]);
    config()->set('database.connections.dyn', ['driver' => 'sqlite', 'database' => ':memory:', 'openbao' => ['role' => 'r', 'dynamic' => true]]);

    $this->artisan('bao:db:rotate', ['connection' => 'bao-sqlite', '--no-interaction' => true])->assertFailed();
    $this->artisan('bao:db:rotate', ['connection' => 'testing', '--force' => true])->expectsOutputToContain('does not manage its password')->assertFailed();
    $this->artisan('bao:db:rotate', ['connection' => 'dyn', '--force' => true])->expectsOutputToContain('no password to rotate')->assertFailed();

    $bao->assertNotWritten('anything');
    expect(array_filter($bao->sent(), fn ($r) => $r instanceof RotateStaticRole))->toBe([]);
});

it('encrypts existing plain text, then rewraps after a key rotation', function (): void {
    Bao::fake();
    commandCustomers();
    DB::table('command_customers')->insert([['name' => 'a', 'card' => '4242'], ['name' => 'b', 'card' => null]]);
    CommandCustomer::create(['name' => 'c', 'card' => '5555']);

    $this->artisan('bao:transit:encrypt', ['model' => CommandCustomer::class])->assertSuccessful();

    $raw = DB::table('command_customers')->pluck('card', 'name');
    expect($raw['a'])->toStartWith('vault:v1:')->and($raw['b'])->toBeNull()->and($raw['c'])->toStartWith('vault:v1:')
        ->and(CommandCustomer::where('name', 'a')->first()?->card)->toBe('4242');

    Bao::transit()->rotate('cards');
    $this->artisan('bao:transit:rewrap', ['model' => CommandCustomer::class])->assertSuccessful();

    expect(DB::table('command_customers')->whereNotNull('card')->pluck('card')->every(fn ($c) => str_starts_with($c, 'vault:v2:')))->toBeTrue()
        ->and(CommandCustomer::where('name', 'c')->first()?->card)->toBe('5555');
});

it('explains a model without Encrypted columns, or no model at all', function (): void {
    Bao::fake();

    $this->artisan('bao:transit:encrypt', ['model' => 'Nope'])->expectsOutputToContain("No Eloquent model 'Nope'")->assertFailed();
});

it('forgets cached logins and credentials', function (): void {
    $bao = Bao::fake()->withDatabaseRole('app', 'app_user', 'first');
    $resolver = new DatabaseCredentialResolver(app(OpenBaoManager::class));
    $resolver->credentials(['role' => 'app']);
    Bao::database()->rotate('app');

    $this->artisan('bao:cache:clear')->assertSuccessful();

    expect($resolver->credentials(['role' => 'app'])['password'])->not->toBe('first');
});
