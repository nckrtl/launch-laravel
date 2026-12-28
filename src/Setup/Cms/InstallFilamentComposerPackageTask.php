<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Cms;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\Tasks\Task;
use Symfony\Component\Process\Process;

class InstallFilamentComposerPackageTask extends Task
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
        if ($this->composerPackageInstalled('filament/filament')) {
            $this->info('Filament is already installed.');

            return true;
        }

        $process = new Process(['composer', 'require', 'filament/filament:^5.2', '-W'], base_path());

        if (! $this->runProcess($process)) {
            $this->error('Failed to install Filament package: '.$process->getErrorOutput());

            return false;
        }

        $this->info('Filament package installed successfully.');

        return true;
    }

    /**
     * Get the task description.
     */
    public function description(): string
    {
        return 'Installing Filament composer package';
    }
}
