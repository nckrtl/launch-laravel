<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\Tasks\Task;

class PublishMigrationsTask extends Task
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
        $this->info('Publishing authentication migrations...');

        $packageMigrationPath = __DIR__.'/../../../resources/stubs/auth/database/migrations';
        $destinationPath = database_path('migrations');
        $migrations = [
            'make_password_nullable_on_users_table.php' => '2026_12_28_000001_make_password_nullable_on_users_table.php',
        ];

        if (! $this->filesystem->isDirectory($packageMigrationPath)) {
            $this->error("Migration source directory not found: {$packageMigrationPath}");

            return false;
        }

        $this->filesystem->ensureDirectoryExists($destinationPath);

        foreach ($migrations as $source => $destination) {
            if ($this->migrationExists($destinationPath, $source)) {
                $this->info("Migration {$source} already exists. Skipping.");

                continue;
            }

            $this->filesystem->copy(
                $packageMigrationPath.'/'.$source,
                $destinationPath.'/'.$destination
            );
            $this->info("Copied migration: {$destination}");
        }

        $this->info('Migrations published successfully.');

        return true;
    }

    /**
     * Check if a migration already exists.
     */
    protected function migrationExists(string $directory, string $fileName): bool
    {
        return $this->filesystem->glob("{$directory}/*_{$fileName}") !== [];
    }

    /**
     * Get the task description.
     */
    public function description(): string
    {
        return 'Publishing authentication migrations';
    }
}
