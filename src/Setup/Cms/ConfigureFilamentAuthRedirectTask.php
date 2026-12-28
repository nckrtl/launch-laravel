<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Cms;

use NckRtl\Launch\Setup\Tasks\KeyringConfigTask;

class ConfigureFilamentAuthRedirectTask extends KeyringConfigTask
{
    public function run(): bool
    {
        if ($this->filesystem->exists(app_path('Http/Controllers/DashboardController.php'))) {
            $this->info('The application has a dashboard, so it stays the home page.');

            return true;
        }

        return $this->replaceKeyringOption('home', "'/dashboard'", "'/admin'");
    }

    public function description(): string
    {
        return 'Configuring Filament auth redirect';
    }
}
