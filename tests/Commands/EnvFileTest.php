<?php

use LuchTech\OpenBao\Support\EnvFile;

it('round-trips every awkward value through quoting', function (string $value): void {
    $file = new EnvFile(commandEnvFile("A=1\nK=old\n"));
    $file->set('K', $value);
    $file->save();

    expect((new EnvFile($file->path))->get('K'))->toBe($value);
})->with(['plain', 'with space', 'has"quote', "has'single", 'dollar$HOME', 'brace${X}', 'back\\slash', 'hash # x', 'bao://secret/app/x#KEY', '', "multi\nline", 'mixed \'"$\\ end']);

it('keeps comments, blank lines, export and other keys exactly as they were', function (): void {
    $path = commandEnvFile("# top\nexport APP_NAME=Shop\n\nSTRIPE_SECRET=\"sk live\" # inline\nOTHER=x\n");
    $file = new EnvFile($path);
    $file->set('STRIPE_SECRET', 'bao://secret/shop/production#STRIPE_SECRET');
    $file->save();

    expect(file_get_contents($path))->toBe("# top\nexport APP_NAME=Shop\n\nSTRIPE_SECRET=\"bao://secret/shop/production#STRIPE_SECRET\"\nOTHER=x\n");
});

it('refuses to edit a value spread over several lines', function (): void {
    (new EnvFile(commandEnvFile("KEY=\"-----BEGIN\nabc\n-----END\"\n")))->set('KEY', 'x');
})->throws(RuntimeException::class, 'spans several lines');

it('refuses to edit a variable set more than once', function (): void {
    (new EnvFile(commandEnvFile("K=a\nK=b\n")))->set('K', 'x');
})->throws(RuntimeException::class, 'K is set 2 times');
