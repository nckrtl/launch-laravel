<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\FrontendLayoutsTask;

class ConfigureAuthFrontendBootstrapTask extends FrontendLayoutsTask
{
    protected function imports(): array
    {
        return [
            'AuthLayout' => '@/components/auth-layout',
            'SettingsLayout' => '@/components/settings-layout',
            'SignedInLayout' => '@/components/app-layout',
        ];
    }

    protected function cases(): array
    {
        return [
            '_name.startsWith("auth/")' => 'AuthLayout',
            '_name.startsWith("settings/")' => '[SignedInLayout, SettingsLayout]',
        ];
    }

    public function description(): string
    {
        return 'Configuring auth frontend bootstrap';
    }
}
