<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use LuchTech\OpenBao\Laravel\OpenBaoManager;

class CacheClearCommand extends Command
{
    protected $signature = 'bao:cache:clear';

    protected $description = 'Forget cached OpenBao logins, database credentials and bao:// config values';

    public function handle(OpenBaoManager $manager): int
    {
        foreach (['token', 'database', 'config'] as $area) {
            $manager->encryptedCache($area)->flush();
        }

        $this->components->info('Forgotten. The next request logs in and reads everything from OpenBao again.');

        return self::SUCCESS;
    }
}
