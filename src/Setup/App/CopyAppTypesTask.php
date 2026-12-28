<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\App;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\Tasks\Task;

class CopyAppTypesTask extends Task
{
    public function __construct(Filesystem $filesystem, ?Command $command = null)
    {
        parent::__construct($filesystem, $command);
    }

    public function run(): bool
    {
        if (! $this->copyFile(
            __DIR__.'/../../../resources/stubs/app/resources/js/types/index.d.ts',
            resource_path('js/types/index.d.ts'),
        )) {
            $this->error('Failed to copy resources/js/types/index.d.ts.');

            return false;
        }

        $this->info('Copied app types.');

        return true;
    }

    public function description(): string
    {
        return 'Copying app types';
    }
}
