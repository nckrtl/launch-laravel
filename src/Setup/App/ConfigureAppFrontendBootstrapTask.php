<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\App;

use NckRtl\Launch\Setup\Tasks\FrontendLayoutsTask;

class ConfigureAppFrontendBootstrapTask extends FrontendLayoutsTask
{
    protected function imports(): array
    {
        return ['SignedInLayout' => '@/components/app-layout'];
    }

    protected function cases(): array
    {
        return ['_name === "Dashboard"' => 'SignedInLayout'];
    }

    public function description(): string
    {
        return 'Configuring app frontend bootstrap';
    }
}
