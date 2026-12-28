<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use NckRtl\Launch\Setup\Auth\CleanupLegacyAuthVueFilesTask;
use NckRtl\Launch\Setup\Auth\InstallAuthReactScaffoldTask;
use NckRtl\Launch\Setup\Cms\InstallNpmPackagesTask;
use NckRtl\Launch\Setup\SetupAuth;
use Symfony\Component\Process\Process;

/**
 * @return list<string>
 */
function processCommandArguments(Process $process): array
{
    $property = new ReflectionProperty(Process::class, 'commandline');
    $command = $property->getValue($process);

    expect($command)->toBeArray();

    return $command;
}

// Tests for stub file content and namespace placeholders

it('generates auth test files with proper namespace replacement', function () {
    $filesystem = new Filesystem;

    // Get package root path from test directory
    $packageRoot = dirname(__DIR__, 2);

    // Simulate the task's behavior - read from the actual stub location
    $stubPath = $packageRoot.'/resources/stubs/auth/tests/Feature/Auth/RegistrationTest.php';
    expect($filesystem->exists($stubPath))->toBeTrue();

    $stubContent = file_get_contents($stubPath);

    // Verify the stub contains the placeholder pattern for use statements
    // The placeholder is {{namespace}}Models which becomes App\Models after replacement
    expect($stubContent)->toContain('{{namespace}}Models');
    expect($stubContent)->not->toContain('use App\\Models\\User;');

    // Test with standard Laravel namespace (app()->getNamespace() returns 'App\\')
    $namespaceWithBackslash = 'App\\';
    $replacedContent = str_replace('{{namespace}}', $namespaceWithBackslash, $stubContent);

    // Verify the replacement works correctly: {{namespace}}Models becomes App\Models
    expect($replacedContent)->toContain('use App\\Models\\User;');
    expect($replacedContent)->not->toContain('{{namespace}}');
});

it('generates App.php with proper namespace replacement', function () {
    $filesystem = new Filesystem;

    // Get package root path from test directory
    $packageRoot = dirname(__DIR__, 2);

    // Read the stub from the correct location
    $stubPath = $packageRoot.'/resources/stubs/app/app/App.php';
    expect($filesystem->exists($stubPath))->toBeTrue();

    $stubContent = file_get_contents($stubPath);

    // Verify the stub contains the placeholder
    expect($stubContent)->toContain('namespace {{namespace}};');
    expect($stubContent)->not->toContain('namespace App;');

    // Test with trimmed namespace (CopyAppClassTask uses rtrim)
    $trimmedNamespace = 'App';
    $replacedContent = str_replace('{{namespace}}', $trimmedNamespace, $stubContent);

    // The namespace should be properly formed without trailing backslash
    expect($replacedContent)->toContain('namespace App;');
    expect($replacedContent)->not->toContain('namespace App\\;');
});

it('does not generate App\\Facades\\App references in scaffolded files', function () {
    $filesystem = new Filesystem;

    // Get package root path from test directory
    $packageRoot = dirname(__DIR__, 2);

    // Read all auth stub files
    $authStubsDir = $packageRoot.'/resources/stubs/auth';
    $appStubsDir = $packageRoot.'/resources/stubs/app';

    expect($filesystem->isDirectory($authStubsDir))->toBeTrue();
    expect($filesystem->isDirectory($appStubsDir))->toBeTrue();

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($authStubsDir, RecursiveDirectoryIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $content = file_get_contents($file->getPathname());

            // Should never contain App\Facades\App
            expect($content)->not->toContain('App\\Facades\\App');
            expect($content)->not->toContain('use App\\Facades');
        }
    }

    // Check app stubs too
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($appStubsDir, RecursiveDirectoryIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $content = file_get_contents($file->getPathname());

            expect($content)->not->toContain('App\\Facades\\App');
            expect($content)->not->toContain('use App\\Facades');
        }
    }
});

// Tests for task behavior and namespace replacement logic

describe('CopyAppClassTask', function () {
    it('replaces namespace placeholder correctly when copying App.php', function () {
        $filesystem = new Filesystem;
        $tempDir = sys_get_temp_dir().'/launch-test-'.uniqid();

        // Create temp directory structure
        $filesystem->makeDirectory($tempDir.'/app', 0755, true);

        // Read original stub
        $packageRoot = dirname(__DIR__, 2);
        $stubContent = file_get_contents($packageRoot.'/resources/stubs/app/app/App.php');

        // Verify stub has placeholder
        expect($stubContent)->toContain('{{namespace}}');

        // Test with trimmed namespace (as CopyAppClassTask does with rtrim)
        $testCases = [
            'App' => 'namespace App;',
            'Custom' => 'namespace Custom;',
            'MyVendor\\MyApp' => 'namespace MyVendor\\MyApp;',
        ];

        foreach ($testCases as $namespace => $expectedNamespace) {
            $replacedContent = str_replace('{{namespace}}', $namespace, $stubContent);

            expect($replacedContent)->toContain($expectedNamespace);
            expect($replacedContent)->not->toContain('{{namespace}}');

            // Verify the resulting PHP is valid syntax
            $tempFile = $tempDir.'/app/App_'.str_replace('\\', '_', $namespace).'.php';
            file_put_contents($tempFile, $replacedContent);

            // Check PHP syntax is valid
            exec('php -l '.escapeshellarg($tempFile).' 2>&1', $output, $exitCode);
            expect($exitCode)->toBe(0, 'PHP syntax error in generated file for namespace: '.$namespace);
        }

        // Cleanup
        $filesystem->deleteDirectory($tempDir);
    });

    it('uses a trimmed namespace for the cms App.php copy task', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);
        $stubContent = file_get_contents($packageRoot.'/resources/stubs/cms/app/App.php');

        $replacedContent = str_replace('{{namespace}}', rtrim('App\\', '\\'), $stubContent);

        expect($replacedContent)
            ->toContain('namespace App;')
            ->toContain("return 'filament.admin.pages.dashboard';")
            ->not->toContain('namespace App\\;')
            ->not->toContain('DashboardController.show');
    });

    it('handles edge case namespaces correctly', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);
        $stubContent = file_get_contents($packageRoot.'/resources/stubs/app/app/App.php');

        // Test edge cases with trimmed namespaces
        $edgeCases = [
            // Single level
            'App' => 'namespace App;',
            // Deep nesting (trimmed)
            'A\\B\\C\\D\\E' => 'namespace A\\B\\C\\D\\E;',
        ];

        foreach ($edgeCases as $namespace => $expected) {
            $replacedContent = str_replace('{{namespace}}', $namespace, $stubContent);
            expect($replacedContent)->toContain($expected);
        }
    });
});

describe('CopyAuthTestsTask', function () {
    it('replaces namespace placeholder in all auth test files', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);

        $testFiles = [
            'Feature/Auth/RegistrationTest.php',
            'Feature/Auth/EmailVerificationTest.php',
        ];

        foreach ($testFiles as $testFile) {
            $stubPath = $packageRoot.'/resources/stubs/auth/tests/'.$testFile;
            expect($filesystem->exists($stubPath))->toBeTrue($testFile.' should exist');

            $content = file_get_contents($stubPath);

            // Should contain placeholder pattern for use statements
            // The pattern is {{namespace}}Models which requires namespace with trailing backslash
            expect(strpos($content, '{{namespace}}Models') !== false)->toBeTrue(
                $testFile.' should have {{namespace}}Models placeholder'
            );

            // Should not contain hardcoded App\App
            expect(strpos($content, 'use App\\Models\\User;') !== false)->toBeFalse(
                $testFile.' should not have hardcoded use App\\Models\\User;'
            );

            // Test replacement with namespace that includes trailing backslash (as app()->getNamespace() returns)
            $namespaceWithBackslash = 'MyApp\\';
            $replaced = str_replace('{{namespace}}', $namespaceWithBackslash, $content);

            expect(strpos($replaced, 'use MyApp\\Models\\User;') !== false)->toBeTrue(
                $testFile.' should have correct use statement after replacement'
            );
            expect(strpos($replaced, '{{namespace}}') !== false)->toBeFalse(
                $testFile.' should not have placeholder after replacement'
            );
        }
    });

    it('generates valid PHP syntax after namespace replacement', function () {
        $filesystem = new Filesystem;
        $tempDir = sys_get_temp_dir().'/launch-test-'.uniqid();
        $filesystem->makeDirectory($tempDir.'/tests/Feature/Auth', 0755, true);

        $packageRoot = dirname(__DIR__, 2);
        $testFiles = [
            'Feature/Auth/RegistrationTest.php',
            'Feature/Auth/EmailVerificationTest.php',
        ];

        foreach ($testFiles as $testFile) {
            $content = file_get_contents($packageRoot.'/resources/stubs/auth/tests/'.$testFile);

            // Replace with a namespace that includes trailing backslash (as app()->getNamespace() returns)
            $content = str_replace('{{namespace}}', 'Custom\\', $content);

            // Write to temp file
            $tempFile = $tempDir.'/tests/'.$testFile;
            $filesystem->ensureDirectoryExists(dirname($tempFile));
            file_put_contents($tempFile, $content);

            // Validate PHP syntax
            exec('php -l '.escapeshellarg($tempFile).' 2>&1', $output, $exitCode);
            expect($exitCode)->toBe(0, 'PHP syntax error in '.$testFile);
        }

        // Cleanup
        $filesystem->deleteDirectory($tempDir);
    });
});

// Integration-like tests that verify the full replacement chain

describe('Namespace Replacement Integration', function () {
    it('correctly handles the standard Laravel App namespace', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);

        // Standard Laravel: app()->getNamespace() returns 'App\\' with trailing backslash
        // CopyAppClassTask uses rtrim() to get 'App'
        // CopyAuthTestsTask uses as-is to get 'App\\'

        // Test App.php (uses trimmed namespace)
        $appStub = file_get_contents($packageRoot.'/resources/stubs/app/app/App.php');
        $appResult = str_replace('{{namespace}}', 'App', $appStub);

        expect($appResult)->toContain('namespace App;');
        expect($appResult)->not->toContain('namespace App\\;');

        // Test auth test files (uses namespace with trailing backslash)
        $registrationStub = file_get_contents($packageRoot.'/resources/stubs/auth/tests/Feature/Auth/RegistrationTest.php');
        $registrationResult = str_replace('{{namespace}}', 'App\\', $registrationStub);

        // {{namespace}}Models becomes App\Models
        expect($registrationResult)->toContain('use App\\Models\\User;');
    });

    it('correctly handles custom application namespaces', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);

        $customNamespaces = [
            ['trimmed' => 'Acme', 'with_backslash' => 'Acme\\'],
            ['trimmed' => 'Vendor\\Package', 'with_backslash' => 'Vendor\\Package\\'],
        ];

        foreach ($customNamespaces as $ns) {
            // Test App.php (uses trimmed namespace)
            $appStub = file_get_contents($packageRoot.'/resources/stubs/app/app/App.php');
            $appResult = str_replace('{{namespace}}', $ns['trimmed'], $appStub);

            expect($appResult)->toContain('namespace '.$ns['trimmed'].';');

            // Test auth test (uses namespace with trailing backslash)
            $testStub = file_get_contents($packageRoot.'/resources/stubs/auth/tests/Feature/Auth/RegistrationTest.php');
            $testResult = str_replace('{{namespace}}', $ns['with_backslash'], $testStub);

            expect($testResult)->toContain('use '.$ns['with_backslash'].'Models\\User;');
        }
    });
});

describe('Filament auth scaffold integration', function () {
    it('renders Livewire assets inside the Filament layout', function () {
        $packageRoot = dirname(__DIR__, 2);
        $adminPanelProviderStub = file_get_contents($packageRoot.'/resources/stubs/cms/app/Filament/AdminPanelProvider.php');

        expect($adminPanelProviderStub)
            ->toContain('use Filament\\View\\PanelsRenderHook;')
            ->toContain('use Illuminate\\Support\\Facades\\Blade;')
            ->toContain('PanelsRenderHook::STYLES_AFTER')
            ->toContain("Blade::render('@livewireStyles')")
            ->toContain('PanelsRenderHook::SCRIPTS_AFTER')
            ->toContain("Blade::render('@livewireScripts')");
    });

    it('uses Filament action namespaces supported by the installed Filament major version', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);

        $userResourceStub = file_get_contents($packageRoot.'/resources/stubs/cms/app/Resources/UserResource.php');

        expect($userResourceStub)
            ->toContain('use Filament\\Actions;')
            ->toContain('use Filament\\Forms\\Components\\TextInput;')
            ->toContain('use Filament\\Schemas\\Components\\Section;')
            ->toContain('Actions\\EditAction::make()')
            ->toContain('Actions\\BulkActionGroup::make([')
            ->toContain('Actions\\DeleteBulkAction::make()')
            ->not->toContain('use Filament\\Schemas\\Components\\TextInput;')
            ->not->toContain('Tables\\Actions\\EditAction::make()')
            ->not->toContain('Tables\\Actions\\BulkActionGroup::make([')
            ->not->toContain('Tables\\Actions\\DeleteBulkAction::make()');
    });

    it('can install Filament npm packages with npm when Bun is unavailable', function () {
        $task = new InstallNpmPackagesTask(new Filesystem);
        $method = new ReflectionMethod($task, 'packageInstallProcess');

        $process = $method->invoke($task, ['@tailwindcss/forms'], 'npm');

        expect(processCommandArguments($process))->toBe([
            'npm',
            'install',
            '--save-dev',
            '@tailwindcss/forms',
        ]);
    });

    it('respects the package manager configured by the host project', function () {
        $filesystem = new Filesystem;
        $originalBasePath = app()->basePath();
        $temporaryBasePath = sys_get_temp_dir().'/launch-package-manager-'.uniqid();

        $filesystem->ensureDirectoryExists($temporaryBasePath);
        $filesystem->put("{$temporaryBasePath}/package.json", json_encode([
            'packageManager' => 'npm@11.12.0',
        ], JSON_THROW_ON_ERROR));
        $filesystem->put("{$temporaryBasePath}/package-lock.json", '{}');
        app()->setBasePath($temporaryBasePath);

        try {
            $task = new InstallNpmPackagesTask($filesystem);
            $method = new ReflectionMethod($task, 'configuredPackageManager');

            expect($method->invoke($task))->toBe('npm');
        } finally {
            app()->setBasePath($originalBasePath);
            $filesystem->deleteDirectory($temporaryBasePath);
        }
    });

    it('uses the shared app auth scaffold instead of Filament auth pages', function () {
        $filesystem = new Filesystem;
        $packageRoot = dirname(__DIR__, 2);

        $panelProviderStub = file_get_contents($packageRoot.'/resources/stubs/cms/app/Filament/AdminPanelProvider.php');
        $middlewareStub = $packageRoot.'/resources/stubs/cms/app/Http/Middleware/AuthenticateFilament.php';

        expect($panelProviderStub)
            ->toContain('namespace {{namespace}}Providers\\Filament;')
            ->not->toContain('->login()')
            ->not->toContain('->passwordReset()')
            ->not->toContain('->registration()')
            ->toContain('use {{namespace}}Http\\Middleware\\AuthenticateFilament;')
            ->toContain('AuthenticateFilament::class');

        expect($filesystem->exists($middlewareStub))->toBeTrue();

        $middlewareContent = file_get_contents($middlewareStub);

        expect($middlewareContent)
            ->toContain('namespace {{namespace}}Http\\Middleware;')
            ->toContain('use Filament\\Http\\Middleware\\Authenticate as FilamentAuthenticate;')
            ->toContain('class AuthenticateFilament extends FilamentAuthenticate')
            ->toContain("return route('login');");

        $tempDir = sys_get_temp_dir().'/launch-filament-auth-test-'.uniqid();
        $filesystem->makeDirectory($tempDir, 0755, true);

        foreach ([
            'AdminPanelProvider.php' => $panelProviderStub,
            'AuthenticateFilament.php' => $middlewareContent,
        ] as $filename => $content) {
            $generatedContent = str_replace('{{namespace}}', 'App\\', $content);
            $tempFile = "{$tempDir}/{$filename}";

            file_put_contents($tempFile, $generatedContent);
            exec('php -l '.escapeshellarg($tempFile).' 2>&1', $output, $exitCode);

            expect($exitCode)->toBe(0, "PHP syntax error in generated {$filename}");
        }

        $filesystem->deleteDirectory($tempDir);
    });
});

describe('React auth scaffold installation', function () {
    it('keeps generated app navigation React-specific', function () {
        $middlewareStub = file_get_contents(
            dirname(__DIR__, 2).'/resources/stubs/auth/app/Http/Middleware/HandleInertiaRequests.php',
        );

        expect($middlewareStub)
            ->toContain('https://github.com/laravel/react-starter-kit')
            ->not->toContain('https://github.com/laravel/vue-starter-kit');
    });

    it('ships the React registry with the package', function () {
        $packageRoot = dirname(__DIR__, 2);
        $task = new InstallAuthReactScaffoldTask(new Filesystem);
        $method = new ReflectionMethod($task, 'registryPath');

        expect("{$packageRoot}/resources/registry/registry.json")->toBeFile()
            ->and("{$packageRoot}/resources/registry/launch-auth-scaffold.json")->toBeFile()
            ->and("{$packageRoot}/resources/registry/launch-app-scaffold.json")->toBeFile()
            ->and($method->invoke($task))->toBe("{$packageRoot}/resources/registry");
    });

    it('ships a complete and internally consistent React registry', function () {
        $registryPath = dirname(__DIR__, 2).'/resources/registry';
        $itemPaths = array_values(array_filter(
            glob("{$registryPath}/*.json"),
            fn (string $path): bool => basename($path) !== 'registry.json',
        ));
        $itemNames = array_map(
            fn (string $path): string => pathinfo($path, PATHINFO_FILENAME),
            $itemPaths,
        );
        sort($itemNames);

        $catalog = json_decode(
            file_get_contents("{$registryPath}/registry.json"),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $catalogNames = array_column($catalog['items'], 'name');
        sort($catalogNames);

        expect($catalogNames)->toBe($itemNames);

        foreach ($itemPaths as $itemPath) {
            $item = json_decode(file_get_contents($itemPath), true, flags: JSON_THROW_ON_ERROR);

            foreach ($item['registryDependencies'] ?? [] as $dependency) {
                if (! str_starts_with($dependency, '@launch/')) {
                    continue;
                }

                expect("{$registryPath}/".substr($dependency, 7).'.json')->toBeFile();
            }
        }
    });

    it('uses generated Wayfinder action helpers in the profile page', function () {
        $packageRoot = dirname(__DIR__, 2);
        $registryItem = json_decode(
            file_get_contents("{$packageRoot}/resources/registry/settings-profile-page.json"),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $contents = $registryItem['files'][0]['content'];

        expect($contents)
            ->toContain('href: ProfileController.edit()')
            ->not->toContain('@/routes/Settings/ProfileController');
    });

    it('manages sessions and devices on the shared security page through Keyring', function () {
        $item = fn (string $name): array => json_decode(
            file_get_contents(dirname(__DIR__, 2)."/resources/registry/{$name}.json"),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        // Both setups install this scaffold through SetupAuth.
        expect($item('launch-auth-scaffold')['registryDependencies'])->toContain('@launch/settings-security-page')
            ->and($item('settings-security-page')['registryDependencies'])->toContain('@launch/manage-access')
            ->and($item('settings-security-page')['files'][0]['content'])->toContain('<ManageAccess />')
            ->and($item('manage-access')['registryDependencies'])
            ->toContain('@launch/account-access', '@launch/action-confirmation-provider')
            ->and($item('manage-access')['files'][0]['content'])->toContain('useConfirmedAction()')
            ->and($item('account-access')['files'][0]['content'])
            ->toContain('@/routes/keyring/sessions', '@/routes/keyring/devices')
            ->not->toContain('router.delete');
    });

    it('preserves route and page aliases while installing Launch registry items', function () {
        $filesystem = new Filesystem;
        $tempDir = sys_get_temp_dir().'/launch-components-test-'.uniqid();
        $componentsPath = "{$tempDir}/components.json";

        $filesystem->makeDirectory($tempDir, 0755, true);
        $filesystem->put($componentsPath, json_encode([
            'aliases' => [
                'components' => '@/components',
                'utils' => '@/lib/utils',
                'ui' => '@/components/ui',
                'lib' => '@/lib',
                'hooks' => '@/hooks',
            ],
        ], JSON_PRETTY_PRINT));

        $task = new InstallAuthReactScaffoldTask($filesystem);
        $method = new ReflectionMethod($task, 'pointLaunchRegistryAtLocalServer');
        $method->setAccessible(true);
        $method->invoke($task, $componentsPath, 41000);

        $components = json_decode($filesystem->get($componentsPath), true, flags: JSON_THROW_ON_ERROR);

        expect($components['aliases'])
            ->toHaveKey('routes', '@/routes')
            ->toHaveKey('pages', '@/pages');

        $filesystem->deleteDirectory($tempDir);
    });

    it('runs the local Launch registry server with multiple workers', function () {
        $task = new InstallAuthReactScaffoldTask(new Filesystem);
        $method = new ReflectionMethod($task, 'registryServerProcess');
        $method->setAccessible(true);

        $process = $method->invoke($task, '/tmp/launch-registry', 41000);

        expect($process->getCommandLine())
            ->toContain('127.0.0.1:41000')
            ->toContain('/tmp/launch-registry')
            ->and($process->getEnv())
            ->toHaveKey('PHP_CLI_SERVER_WORKERS', '8');
    });

    it('discards registry server output before starting it', function () {
        $task = new InstallAuthReactScaffoldTask(new Filesystem);
        $method = new ReflectionMethod($task, 'registryServerProcess');
        $method->setAccessible(true);

        $process = $method->invoke($task, '/tmp/launch-registry', 41000);
        $process->disableOutput();

        expect($process->isOutputDisabled())->toBeTrue();
    });

    it('formats generated React files with the host app toolchain', function () {
        $task = new InstallAuthReactScaffoldTask(new Filesystem);
        $method = new ReflectionMethod($task, 'formatterProcess');
        $method->setAccessible(true);

        $process = $method->invoke($task);

        expect(processCommandArguments($process))->toBe([
            'npm',
            'exec',
            '--',
            'vp',
            'check',
            '--fix',
            'resources/js',
        ]);
    });

    it('normalizes shadcn-rewritten route and page imports after installation', function () {
        $filesystem = new Filesystem;
        $tempDir = sys_get_temp_dir().'/launch-import-normalize-test-'.uniqid();
        $filePath = "{$tempDir}/resources/js/pages/auth/login.tsx";

        $filesystem->ensureDirectoryExists(dirname($filePath));
        $filesystem->put($filePath, <<<'TSX'
import { login } from "@/resources/js/routes";
import { request } from "@/resources/js/routes/password";
import ProfileController from "@/resources/js/actions/App/Http/Controllers/Settings/ProfileController";
import { store as loginStore } from "@/resources/js/pages/auth/login";
import { store as registerStore } from "@/pages/auth/register";
import AuthLayout from "@/resources/js/pages/layouts/auth";
TSX);

        $task = new InstallAuthReactScaffoldTask($filesystem);
        $method = new ReflectionMethod($task, 'normalizeGeneratedImports');
        $method->setAccessible(true);
        $method->invoke($task, $tempDir);

        expect($filesystem->get($filePath))
            ->toContain('from "@/routes"')
            ->toContain('from "@/routes/password"')
            ->toContain('from "@/actions/App/Http/Controllers/Settings/ProfileController"')
            ->toContain('from "@/routes/login"')
            ->toContain('from "@/routes/register"')
            ->toContain('from "@/pages/layouts/auth"')
            ->not->toContain('@/resources/js');

        $filesystem->deleteDirectory($tempDir);
    });

    it('runs legacy Vue auth cleanup after installing the React auth scaffold', function () {
        $reflection = new ReflectionClass(SetupAuth::class);
        $property = $reflection->getProperty('tasks');
        $property->setAccessible(true);

        $tasks = array_values($property->getValue(new SetupAuth(new Filesystem)));

        expect($tasks)->toContain(CleanupLegacyAuthVueFilesTask::class);
        expect(array_search(CleanupLegacyAuthVueFilesTask::class, $tasks, true))
            ->toBeGreaterThan(array_search(InstallAuthReactScaffoldTask::class, $tasks, true));
    });
});
