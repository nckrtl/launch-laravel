<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Cms;

use NckRtl\Launch\Setup\Tasks\InstallNodePackagesTask;

class InstallNpmPackagesTask extends InstallNodePackagesTask
{
    protected function packages(): array
    {
        return ['@tailwindcss/forms', '@tailwindcss/typography'];
    }

    public function description(): string
    {
        return 'Installing npm packages (@tailwindcss/forms and @tailwindcss/typography)';
    }
}
