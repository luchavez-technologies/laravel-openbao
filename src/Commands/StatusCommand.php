<?php

namespace LuchTech\OpenBao\Commands;

use Illuminate\Console\Command;
use LuchTech\OpenBao\Exceptions\OpenBaoException;
use LuchTech\OpenBao\Laravel\OpenBaoManager;

use function Laravel\Prompts\table;

class StatusCommand extends Command
{
    use ReadsInput;

    protected $signature = 'bao:status {connection? : A connection from config/openbao.php}';

    protected $description = 'Show the OpenBao server, and who this app is logged in as';

    public function handle(OpenBaoManager $manager): int
    {
        $name = $this->stringInput($this->argument('connection')) ?? $manager->defaultConnection();
        $auth = config("openbao.connections.{$name}.auth.driver", 'token');

        try {
            $bao = $manager->connection($name);
            $health = $bao->sys()->health();
        } catch (OpenBaoException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $rows = [
            ['Connection', $name],
            ['Address', $bao->connector()->address],
            ['Namespace', $bao->connector()->namespace ?? '(root)'],
            ['Version', $health->version],
            ['Sealed', $health->sealed ? 'yes' : 'no'],
            ['Login', is_string($auth) ? $auth : 'token'],
        ];

        if (! $health->isReady()) {
            table(['', ''], $rows);
            $this->components->error('OpenBao is not ready to serve secrets (sealed, uninitialised or standby).');

            return self::FAILURE;
        }

        try {
            $token = $bao->token()->lookup();
        } catch (OpenBaoException $e) {
            table(['', ''], $rows);
            $this->components->error('Could not log in: '.$e->getMessage());

            return self::FAILURE;
        }

        $rows[] = ['Logged in as', $token->displayName];
        $rows[] = ['Policies', implode(', ', $token->policies)];
        $rows[] = ['Token expires', $token->ttl === 0 ? 'never' : $token->ttl.'s'];
        table(['', ''], $rows);

        if ($token->isRoot()) {
            $this->components->warn('This app uses a root token. Give it a login with only the policies it needs.');
        }

        return self::SUCCESS;
    }
}
