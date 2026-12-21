<?php

use LuchTech\OpenBao\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

uses()->group('integration')->in('Integration');

require_once __DIR__.'/Unit/Helpers.php';
require_once __DIR__.'/Integration/Helpers.php';
require_once __DIR__.'/Commands/Helpers.php';
