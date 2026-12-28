<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\Task;
use Symfony\Component\Process\Process;

class InstallKeyringComposerPackageTask extends Task
{
    public function run(): bool
    {
        if ($this->composerPackageInstalled(KeyringPackages::COMPOSER, KeyringPackages::COMPOSER_VERSION)) {
            $this->info('Keyring is already installed.');

            return true;
        }

        $process = $this->composerProcess();

        if (! $this->runProcess($process)) {
            $this->error('Failed to install Keyring: '.$process->getErrorOutput());

            return false;
        }

        $this->info('Keyring installed successfully.');

        return true;
    }

    public function description(): string
    {
        return 'Installing the Keyring Composer package';
    }

    protected function composerProcess(): Process
    {
        return new Process([
            'composer',
            'require',
            KeyringPackages::COMPOSER.':'.KeyringPackages::COMPOSER_VERSION,
            '-W',
        ], base_path());
    }
}
