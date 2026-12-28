<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Cms;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ServiceProvider;
use NckRtl\Launch\Setup\Tasks\Task;

class RegisterFilamentServiceProviderTask extends Task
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
        $providersPath = base_path('bootstrap/providers.php');

        if (! $this->filesystem->exists($providersPath)) {
            $this->error('bootstrap/providers.php file not found');

            return false;
        }

        if (str_contains($this->filesystem->get($providersPath), 'AdminPanelProvider::class')) {
            $this->info('AdminPanelProvider is already registered.');

            return true;
        }

        if (! ServiceProvider::addProviderToBootstrapFile('App\\Providers\\Filament\\AdminPanelProvider', $providersPath)) {
            $this->error('Failed to register AdminPanelProvider in bootstrap/providers.php');

            return false;
        }

        $this->info('AdminPanelProvider registered successfully in bootstrap/providers.php');

        return true;
    }

    /**
     * Get the task description.
     */
    public function description(): string
    {
        return 'Registering AdminPanelProvider';
    }
}
