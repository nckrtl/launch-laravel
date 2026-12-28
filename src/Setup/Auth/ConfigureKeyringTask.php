<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\KeyringConfigTask;

class ConfigureKeyringTask extends KeyringConfigTask
{
    public function run(): bool
    {
        // Keyring's emails about a new sign-in method link to this page.
        return $this->replaceKeyringOption('authenticators_url', 'null', "'/settings/security'");
    }

    public function description(): string
    {
        return 'Pointing Keyring at the security settings page';
    }
}
