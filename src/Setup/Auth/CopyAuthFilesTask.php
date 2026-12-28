<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\Task;

class CopyAuthFilesTask extends Task
{
    public function run(): bool
    {
        if (! $this->copyDirectory(
            dirname(__DIR__, 3).'/resources/stubs/auth/app',
            app_path(),
            ['{{namespace}}' => app()->getNamespace()],
        )) {
            $this->error('Failed to copy the account settings controllers, requests and middleware.');

            return false;
        }

        $this->info('Copied the account settings controllers, requests and middleware.');

        return true;
    }

    public function description(): string
    {
        return 'Copying account settings files';
    }
}
