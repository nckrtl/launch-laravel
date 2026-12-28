<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\InstallNodePackagesTask;

class InstallKeyringNodePackageTask extends InstallNodePackagesTask
{
    public function run(): bool
    {
        $required = $this->readJson(base_path('package.json'))['dependencies'][KeyringPackages::NODE] ?? null;
        $installed = $this->readJson(base_path('node_modules/'.KeyringPackages::NODE.'/package.json'))['version'] ?? null;

        if ($required === KeyringPackages::NODE_VERSION && $installed === KeyringPackages::NODE_VERSION) {
            $this->info('The Keyring browser package is already installed.');

            return true;
        }

        return parent::run();
    }

    protected function packages(): array
    {
        return [KeyringPackages::NODE.'@'.KeyringPackages::NODE_VERSION];
    }

    protected function installCommand(string $packageManager): array
    {
        return match ($packageManager) {
            'bun' => ['bun', 'add', '--exact'],
            default => ['npm', 'install', '--save-exact'],
        };
    }

    public function description(): string
    {
        return 'Installing the Keyring browser package';
    }
}
