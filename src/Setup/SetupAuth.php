<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup;

use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\Auth\CheckApplicationTask;
use NckRtl\Launch\Setup\Auth\CleanupLegacyAuthVueFilesTask;
use NckRtl\Launch\Setup\Auth\ConfigureAuthFrontendBootstrapTask;
use NckRtl\Launch\Setup\Auth\ConfigureKeyringTask;
use NckRtl\Launch\Setup\Auth\CopyAuthFilesTask;
use NckRtl\Launch\Setup\Auth\CopyAuthTestsTask;
use NckRtl\Launch\Setup\Auth\CopyLoginLinkConfigTask;
use NckRtl\Launch\Setup\Auth\InstallAuthReactScaffoldTask;
use NckRtl\Launch\Setup\Auth\InstallKeyringComposerPackageTask;
use NckRtl\Launch\Setup\Auth\InstallKeyringNodePackageTask;
use NckRtl\Launch\Setup\Auth\InstallKeyringTask;
use NckRtl\Launch\Setup\Auth\InstallLoginLinkTask;
use NckRtl\Launch\Setup\Auth\PublishMigrationsTask;
use NckRtl\Launch\Setup\Auth\RegisterSettingsRoutesTask;
use NckRtl\Launch\Setup\Auth\UpdateDatabaseSeederTask;
use NckRtl\Launch\Setup\Auth\UpdateUserModelTask;
use NckRtl\Launch\Setup\Auth\UpdateUsersMigrationTask;

class SetupAuth extends Setup
{
    /**
     * The tasks to run.
     *
     * @var array
     */
    protected $tasks = [
        CheckApplicationTask::class,
        InstallKeyringComposerPackageTask::class,
        InstallLoginLinkTask::class,
        InstallKeyringTask::class,
        ConfigureKeyringTask::class,
        CopyLoginLinkConfigTask::class,
        UpdateUserModelTask::class,
        UpdateUsersMigrationTask::class,
        PublishMigrationsTask::class,
        CopyAuthFilesTask::class,
        RegisterSettingsRoutesTask::class,
        InstallKeyringNodePackageTask::class,
        InstallAuthReactScaffoldTask::class,
        ConfigureAuthFrontendBootstrapTask::class,
        CleanupLegacyAuthVueFilesTask::class,
        CopyAuthTestsTask::class,
        UpdateDatabaseSeederTask::class,
    ];

    /**
     * Create a new setup instance.
     *
     * @return void
     */
    public function __construct(Filesystem $filesystem)
    {
        parent::__construct($filesystem);
    }
}
