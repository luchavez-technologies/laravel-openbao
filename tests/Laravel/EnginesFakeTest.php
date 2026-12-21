<?php

use Illuminate\Database\Eloquent\Model;
use LuchTech\OpenBao\Casts\Encrypted;
use LuchTech\OpenBao\Exceptions\InvalidRequestException;
use LuchTech\OpenBao\Facades\Bao;
use LuchTech\OpenBao\Http\Requests\Transit\Encrypt;

class EncryptedCard extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['number' => Encrypted::using('payments'), 'note' => Encrypted::class.':notes,transit'];
    }
}

it('fakes transit: round trip, rotation, rewrap and a wrong key', function (): void {
    Bao::fake();
    $transit = Bao::transit();

    $ciphertext = $transit->encrypt('payments', '4242');
    expect($ciphertext)->toStartWith('vault:v1:')->not->toContain('4242')
        ->and($transit->decrypt('payments', $ciphertext))->toBe('4242');

    $transit->rotate('payments');
    expect($transit->rewrap('payments', $ciphertext))->toStartWith('vault:v2:')
        ->and($transit->key('payments')->latestVersion)->toBe(2);

    expect(fn () => $transit->decrypt('other', $ciphertext))->toThrow(InvalidRequestException::class);
});

it('keeps only ciphertext in the model\'s attributes', function (): void {
    $bao = Bao::fake();

    $card = new EncryptedCard(['number' => '4242 4242', 'note' => null]);

    expect($card->getAttributes()['number'])->toStartWith('vault:v1:')
        ->and($card->getAttributes()['note'])->toBeNull()
        ->and($card->number)->toBe('4242 4242');

    $bao->assertSent(Encrypt::class, fn (Encrypt $r): bool => $r->key === 'payments' && $r->plaintext() === '4242 4242');
});

it('reads a column that is not encrypted yet as it is', function (): void {
    Bao::fake();

    $card = (new EncryptedCard)->setRawAttributes(['number' => 'legacy plain']);

    expect($card->number)->toBe('legacy plain')
        ->and(Encrypted::using('k', 'transit', 'ops'))->toBe(Encrypted::class.':k,transit,ops');
});

it('fakes database credentials: static rotation, dynamic leases', function (): void {
    Bao::fake()
        ->withDatabaseRole('app', 'app_user', 'first')
        ->withDatabaseRole('report', 'report', dynamic: true);
    $db = Bao::database();

    expect($db->staticCredentials('app')->password())->toBe('first');
    $db->rotate('app');
    expect($db->staticCredentials('app')->password())->not->toBe('first');

    $creds = $db->credentials('report');
    expect($creds->isDynamic())->toBeTrue()
        ->and($creds->username)->toStartWith('report-')
        ->and(Bao::sys()->renewLease((string) $creds->leaseId, 60)->ttl)->toBe(60);

    Bao::sys()->revokeLease((string) $creds->leaseId);
    expect(fn () => Bao::sys()->renewLease((string) $creds->leaseId))->toThrow(InvalidRequestException::class)
        ->and(fn () => $db->staticCredentials('nope'))->toThrow(InvalidRequestException::class, 'unknown role: nope');
});

it('never shows a database password in a dump or a cache', function (): void {
    Bao::fake()->withDatabaseRole('app', 'app_user', 'hunter2-secret');
    $creds = Bao::database()->staticCredentials('app');

    expect(print_r($creds, true))->not->toContain('hunter2-secret')->toContain('app_user')
        ->and(fn () => serialize($creds))->toThrow(LogicException::class);
});
