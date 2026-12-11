<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand as BaseServeCommand;
use Illuminate\Support\Collection;
use Symfony\Component\Process\Process;

/**
 * Override the default `php artisan serve` so the built-in PHP server
 * uses the project root as its document root (matching the shared-hosting
 * layout and LocalValetDriver). Security blocking is handled by server.php.
 */
class ServeCommand extends BaseServeCommand
{
    /**
     * Start a new server process — uses base_path() as the working
     * directory instead of public_path().
     */
    protected function startProcess($hasEnvironment)
    {
        $process = new Process($this->serverCommand(), base_path(), (new Collection($_ENV))->mapWithKeys(function ($value, $key) use ($hasEnvironment) {
            if ($this->option('no-reload') || ! $hasEnvironment) {
                return [$key => $value];
            }

            return in_array($key, static::$passthroughVariables) ? [$key => $value] : [$key => false];
        })->merge(['PHP_CLI_SERVER_WORKERS' => $this->phpServerWorkers])->all());

        $this->trap(fn () => [SIGTERM, SIGINT, SIGHUP, SIGUSR1, SIGUSR2, SIGQUIT], function ($signal) use ($process) {
            if ($process->isRunning()) {
                $process->stop(10, $signal);
            }

            exit;
        });

        $process->start($this->handleProcessOutput());

        return $process;
    }
}
