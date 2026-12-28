<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Tasks;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

abstract class Task implements TaskInterface
{
    protected Filesystem $filesystem;

    protected ?Command $command;

    /**
     * Create a new task instance.
     *
     * @return void
     */
    public function __construct(Filesystem $filesystem, ?Command $command = null)
    {
        $this->filesystem = $filesystem;
        $this->command = $command;
    }

    /**
     * Output an info message.
     */
    protected function info(string $message): void
    {
        if ($this->command) {
            $this->command->info($message);
        }
    }

    /**
     * Output an error message.
     */
    protected function error(string $message): void
    {
        if ($this->command) {
            $this->command->error($message);
        }
    }

    /**
     * Run a process in the host application, streaming its output to the command.
     */
    protected function runProcess(Process $process, int $timeout = 300): bool
    {
        $process->setTimeout($timeout);
        $process->run($this->command ? fn (string $type, string $buffer) => $this->command->line($buffer) : null);

        return $process->isSuccessful();
    }

    /**
     * Whether Composer already has the package, as the application requires it.
     *
     * With a version, both the requirement and the installed package must be exactly that version.
     */
    protected function composerPackageInstalled(string $package, ?string $version = null): bool
    {
        $required = $this->readJson(base_path('composer.json'));
        $installed = $this->readJson(base_path('vendor/composer/installed.json'));
        $constraint = $required['require'][$package] ?? $required['require-dev'][$package] ?? null;

        if (! is_string($constraint) || ($version !== null && $constraint !== $version)) {
            return false;
        }

        foreach ($installed['packages'] ?? [] as $candidate) {
            if (($candidate['name'] ?? null) === $package) {
                return $version === null || ltrim((string) ($candidate['version'] ?? ''), 'v') === $version;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function readJson(string $path): array
    {
        if (! $this->filesystem->exists($path)) {
            return [];
        }

        $contents = json_decode($this->filesystem->get($path), true);

        return is_array($contents) ? $contents : [];
    }

    /**
     * Copy a file, replacing placeholders.
     */
    protected function copyFile(string $from, string $to, array $replacements = []): bool
    {
        if (! $this->filesystem->exists($from)) {
            $this->error("Source file not found: {$from}");

            return false;
        }

        $this->filesystem->ensureDirectoryExists(dirname($to));

        $contents = $this->filesystem->get($from);

        foreach ($replacements as $search => $replace) {
            $contents = str_replace($search, $replace, $contents);
        }

        return $this->filesystem->put($to, $contents) !== false;
    }

    /**
     * Copy a directory recursively.
     */
    protected function copyDirectory(string $from, string $to, array $replacements = []): bool
    {
        if (! $this->filesystem->isDirectory($from)) {
            $this->error("Source directory not found: {$from}");

            return false;
        }

        $this->filesystem->ensureDirectoryExists($to);

        $files = $this->filesystem->allFiles($from);

        foreach ($files as $file) {
            $fromPath = $file->getPathname();
            $relativePath = $file->getRelativePathname();
            $toPath = $to.'/'.$relativePath;

            if (! $this->copyFile($fromPath, $toPath, $replacements)) {
                return false;
            }
        }

        return true;
    }
}
