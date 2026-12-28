<?php

declare(strict_types=1);

namespace NckRtl\Launch\Setup\Tasks;

/**
 * Maps page names to layouts in the starterkit's resources/js/app.tsx, and
 * leaves everything else in the file alone.
 */
abstract class FrontendLayoutsTask extends Task
{
    private const string INERTIA_IMPORT = 'import { createInertiaApp } from "@inertiajs/react";';

    private const string RESOLVER = 'switch (true) {';

    /**
     * The starterkit's own tests keep the names AppLayout and AppToaster out of
     * this file, because a page has no layout unless it's mapped to one.
     *
     * @return array<string, string> Layout components and the modules they come from.
     */
    abstract protected function imports(): array;

    /**
     * @return array<string, string> Case expressions and the layout each returns.
     */
    abstract protected function cases(): array;

    public function run(): bool
    {
        $path = resource_path('js/app.tsx');

        if (! $this->filesystem->exists($path)) {
            $this->error('resources/js/app.tsx not found.');

            return false;
        }

        $contents = $this->filesystem->get($path);

        if (! str_contains($contents, self::INERTIA_IMPORT) || ! str_contains($contents, self::RESOLVER)) {
            $this->error('Could not adapt resources/js/app.tsx. It needs the starterkit\'s createInertiaApp import and `layout: (_name) => { switch (true) { ... } }` resolver.');

            return false;
        }

        $updated = $this->addCases($this->addImports($contents));

        if ($updated !== $contents && $this->filesystem->put($path, $updated) === false) {
            $this->error('Failed to update resources/js/app.tsx.');

            return false;
        }

        $this->info('Page layouts configured in resources/js/app.tsx.');

        return true;
    }

    private function addImports(string $contents): string
    {
        $lines = '';

        foreach ($this->imports() as $component => $module) {
            $line = "import {$component} from \"{$module}\";";

            if (! str_contains($contents, $line)) {
                $lines .= "\n{$line}";
            }
        }

        return $this->insertAfter($contents, self::INERTIA_IMPORT, $lines);
    }

    private function addCases(string $contents): string
    {
        $lines = '';

        foreach ($this->cases() as $expression => $layout) {
            if (! str_contains($contents, "case {$expression}:")) {
                $lines .= "\n            case {$expression}:\n                return {$layout};";
            }
        }

        return $this->insertAfter($contents, self::RESOLVER, $lines);
    }

    private function insertAfter(string $contents, string $marker, string $lines): string
    {
        return substr_replace($contents, $lines, (int) strpos($contents, $marker) + strlen($marker), 0);
    }
}
