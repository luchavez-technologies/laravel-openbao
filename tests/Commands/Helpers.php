<?php

/**
 * A throwaway .env file for one test.
 */
function commandEnvFile(string $contents): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'bao-env-');
    file_put_contents($path, $contents);
    register_shutdown_function(fn () => @unlink($path));

    return $path;
}
