<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use NckRtl\Launch\Setup\Tasks\Task;

class RegisterSettingsRoutesTask extends Task
{
    private const string SETTINGS_REQUIRE = "require __DIR__.'/settings.php';";

    public function run(): bool
    {
        $webRoutesPath = base_path('routes/web.php');

        if (! $this->filesystem->exists($webRoutesPath)) {
            $this->error('routes/web.php not found.');

            return false;
        }

        if (! $this->copyFile(
            dirname(__DIR__, 3).'/resources/stubs/auth/routes/settings.php',
            base_path('routes/settings.php'),
            ['{{namespace}}' => app()->getNamespace()],
        )) {
            $this->error('Failed to copy routes/settings.php.');

            return false;
        }

        $contents = $this->filesystem->get($webRoutesPath);

        if (! str_contains($contents, self::SETTINGS_REQUIRE)
            && $this->filesystem->put($webRoutesPath, rtrim($contents).PHP_EOL.PHP_EOL.self::SETTINGS_REQUIRE.PHP_EOL) === false) {
            $this->error('Failed to register the settings routes in routes/web.php.');

            return false;
        }

        $this->info('Settings routes registered.');

        return true;
    }

    public function description(): string
    {
        return 'Registering settings routes';
    }
}
