<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Tasks;

use Symfony\Component\Process\Process;

abstract class InstallNodePackagesTask extends Task
{
    /**
     * @return list<string>
     */
    abstract protected function packages(): array;

    /**
     * Run the task.
     */
    public function run(): bool
    {
        $packageManager = $this->packageManager();

        if ($packageManager === null) {
            $this->error('Failed to install npm packages: neither bun nor npm is available.');

            return false;
        }

        $this->info("Installing npm packages via {$packageManager}...");

        $process = $this->packageInstallProcess($this->packages(), $packageManager);

        if (! $this->runProcess($process)) {
            $this->error('Failed to install npm packages: '.$process->getErrorOutput());

            return false;
        }

        $this->info('NPM packages installed successfully.');

        return true;
    }

    /**
     * @param  list<string>  $packages
     */
    protected function packageInstallProcess(array $packages, string $packageManager): Process
    {
        return new Process([...$this->installCommand($packageManager), ...$packages], base_path());
    }

    /**
     * @return list<string>
     */
    protected function installCommand(string $packageManager): array
    {
        return match ($packageManager) {
            'bun' => ['bun', 'add', '-D'],
            default => ['npm', 'install', '--save-dev'],
        };
    }

    protected function packageManager(): ?string
    {
        $configuredPackageManager = $this->configuredPackageManager();

        if ($configuredPackageManager !== null) {
            return $this->executableExists($configuredPackageManager)
                ? $configuredPackageManager
                : null;
        }

        if ($this->executableExists('bun')) {
            return 'bun';
        }

        if ($this->executableExists('npm')) {
            return 'npm';
        }

        return null;
    }

    protected function configuredPackageManager(): ?string
    {
        $packageJsonPath = base_path('package.json');

        if ($this->filesystem->exists($packageJsonPath)) {
            $packageJson = json_decode($this->filesystem->get($packageJsonPath), true);
            $packageManager = is_array($packageJson) ? ($packageJson['packageManager'] ?? null) : null;

            if (is_string($packageManager)) {
                if (str_starts_with($packageManager, 'npm@')) {
                    return 'npm';
                }

                if (str_starts_with($packageManager, 'bun@')) {
                    return 'bun';
                }
            }
        }

        if ($this->filesystem->exists(base_path('package-lock.json'))) {
            return 'npm';
        }

        if ($this->filesystem->exists(base_path('bun.lock')) || $this->filesystem->exists(base_path('bun.lockb'))) {
            return 'bun';
        }

        return null;
    }

    protected function executableExists(string $executable): bool
    {
        $process = new Process(['sh', '-lc', 'command -v "$1"', 'sh', $executable]);
        $process->run();

        return $process->isSuccessful();
    }
}
