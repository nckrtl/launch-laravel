<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\App;

use NckRtl\Launch\Setup\Tasks\KeyringConfigTask;

class ConfigureAppHomeTask extends KeyringConfigTask
{
    public function run(): bool
    {
        // The Filament setup makes the panel home while there is no dashboard.
        return $this->replaceKeyringOption('home', "'/admin'", "'/dashboard'");
    }

    public function description(): string
    {
        return 'Making the dashboard the home page';
    }
}
