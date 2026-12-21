<?php

arch('it will not use debugging functions')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->each->not->toBeUsed();

arch('the client works without Laravel')
    ->expect('LuchTech\OpenBao')
    ->not->toUse('Illuminate')
    ->ignoring(['LuchTech\OpenBao\OpenBaoServiceProvider', 'LuchTech\OpenBao\Facades', 'LuchTech\OpenBao\Laravel', 'LuchTech\OpenBao\Casts', 'LuchTech\OpenBao\Commands']);

arch('every exception is an OpenBaoException')
    ->expect('LuchTech\OpenBao\Exceptions')
    ->classes()
    ->toExtend('LuchTech\OpenBao\Exceptions\OpenBaoException')
    ->ignoring(['LuchTech\OpenBao\Exceptions\OpenBaoException', 'LuchTech\OpenBao\Exceptions\ErrorMapper']);

arch('requests stay internal')
    ->expect('LuchTech\OpenBao\Http\Requests')
    ->toExtend('LuchTech\OpenBao\Http\Requests\OpenBaoRequest')
    ->ignoring('LuchTech\OpenBao\Http\Requests\OpenBaoRequest');
