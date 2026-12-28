<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\Tasks\Task;
use Symfony\Component\Process\Process;

class InstallLoginLinkTask extends Task
{
    /**
     * Create a new task instance.
     *
     * @return void
     */
    public function __construct(Filesystem $filesystem, ?Command $command = null)
    {
        parent::__construct($filesystem, $command);
    }

    /**
     * Run the task.
     */
    public function run(): bool
    {
        if ($this->composerPackageInstalled('spatie/laravel-login-link')) {
            $this->info('spatie/laravel-login-link is already installed.');

            return true;
        }

        $process = new Process(['composer', 'require', 'spatie/laravel-login-link', '--dev'], base_path());

        if (! $this->runProcess($process)) {
            $this->error('Failed to install spatie/laravel-login-link: '.$process->getErrorOutput());

            return false;
        }

        $this->info('spatie/laravel-login-link installed successfully.');

        return true;
    }

    /**
     * Get the task description.
     */
    public function description(): string
    {
        return 'Installing spatie/laravel-login-link package';
    }
}
