<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\Task;
use Symfony\Component\Process\Process;

/**
 * Publishes Keyring's config, migrations, provider and actions.
 *
 * The installer never overwrites a file and never adds a migration twice, so
 * it is safe to run on every setup.
 */
class InstallKeyringTask extends Task
{
    private const array FACTORS = ['totp', 'passkeys'];

    private const array FEATURES = [
        'registration',
        'reset-passwords',
        'email-verification',
        'update-passwords',
        'manage-authenticators',
        'devices',
        'email-changes',
        'security-log',
    ];

    public function run(): bool
    {
        $providers = base_path('bootstrap/providers.php');
        $registered = $this->providersWithKeyring($providers);
        $process = $this->installProcess();

        if (! $this->runProcess($process, 120)) {
            $this->error('Failed to run keyring:install: '.$process->getErrorOutput().$process->getOutput());

            return false;
        }

        foreach ([config_path('keyring.php'), app_path('Providers/KeyringServiceProvider.php'), app_path('Actions/Keyring/CreateNewUser.php')] as $path) {
            if (! $this->filesystem->exists($path)) {
                $this->error("keyring:install did not publish {$path}.");

                return false;
            }
        }

        // The installer sorts and rewrites this file even when it has nothing to
        // add, which would undo the application's own formatting.
        if ($registered !== null) {
            $this->filesystem->put($providers, $registered);
        }

        if ($this->providersWithKeyring($providers) === null) {
            $this->error('keyring:install could not register KeyringServiceProvider in bootstrap/providers.php.');

            return false;
        }

        $this->info('Keyring config, migrations, provider and actions published.');

        return true;
    }

    public function description(): string
    {
        return 'Publishing Keyring files';
    }

    /**
     * The contents of bootstrap/providers.php, or null while Keyring's provider isn't in it.
     */
    private function providersWithKeyring(string $path): ?string
    {
        $contents = $this->filesystem->exists($path) ? $this->filesystem->get($path) : '';

        return str_contains($contents, 'KeyringServiceProvider::class') ? $contents : null;
    }

    protected function installProcess(): Process
    {
        return new Process([
            'php',
            'artisan',
            'keyring:install',
            '-n',
            ...array_map(fn (string $factor): string => "--factor={$factor}", self::FACTORS),
            '--optional-second-factor',
            ...array_map(fn (string $feature): string => "--feature={$feature}", self::FEATURES),
        ], base_path());
    }
}
