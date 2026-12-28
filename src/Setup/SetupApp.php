<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup;

use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\App\ConfigureAppFrontendBootstrapTask;
use NckRtl\Launch\Setup\App\ConfigureAppHomeTask;
use NckRtl\Launch\Setup\App\CopyAppClassTask;
use NckRtl\Launch\Setup\App\CopyAppControllersTask;
use NckRtl\Launch\Setup\App\CopyAppTestsTask;
use NckRtl\Launch\Setup\App\CopyAppTypesTask;
use NckRtl\Launch\Setup\App\InstallAppReactScaffoldTask;
use NckRtl\Launch\Setup\App\RegisterAppRoutesTask;
use NckRtl\Launch\Setup\App\RunSetupAuthTask;

class SetupApp extends Setup
{
    /**
     * The tasks to run.
     *
     * Sets up a full application with authentication, dashboard, and settings.
     * Does NOT include Filament - run `launch:setup filament` separately if needed.
     *
     * @var array
     */
    protected $tasks = [
        CopyAppClassTask::class,
        RunSetupAuthTask::class,
        CopyAppControllersTask::class,
        RegisterAppRoutesTask::class,
        ConfigureAppHomeTask::class,
        InstallAppReactScaffoldTask::class,
        ConfigureAppFrontendBootstrapTask::class,
        CopyAppTypesTask::class,
        CopyAppTestsTask::class,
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
