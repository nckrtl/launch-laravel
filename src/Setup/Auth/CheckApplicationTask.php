<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Auth;

use Illuminate\Support\Facades\Route;
use NckRtl\Launch\Setup\Tasks\Task;

/**
 * Stops before anything is written when Keyring could not become the
 * application's only authentication stack.
 */
class CheckApplicationTask extends Task
{
    public function run(): bool
    {
        if (app()->getNamespace() !== 'App\\') {
            $this->error('Keyring publishes its provider and actions in the App namespace, so this setup needs an application that uses it.');

            return false;
        }

        // Once Keyring is required, the route is its own.
        if (! $this->composerPackageInstalled(KeyringPackages::COMPOSER) && Route::has('login')) {
            $this->error('This application already registers a [login] route. Remove its current authentication before running this setup: converting it is not supported. See the README.');

            return false;
        }

        return true;
    }

    public function description(): string
    {
        return 'Checking for existing authentication';
    }
}
