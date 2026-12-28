<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use NckRtl\Launch\Setup\App\ConfigureAppFrontendBootstrapTask;
use NckRtl\Launch\Setup\App\ConfigureAppHomeTask;
use NckRtl\Launch\Setup\App\RunSetupAuthTask;
use NckRtl\Launch\Setup\Auth\CheckApplicationTask;
use NckRtl\Launch\Setup\Auth\ConfigureAuthFrontendBootstrapTask;
use NckRtl\Launch\Setup\Auth\ConfigureKeyringTask;
use NckRtl\Launch\Setup\Auth\InstallKeyringComposerPackageTask;
use NckRtl\Launch\Setup\Auth\InstallKeyringNodePackageTask;
use NckRtl\Launch\Setup\Auth\InstallKeyringTask;
use NckRtl\Launch\Setup\Auth\KeyringPackages;
use NckRtl\Launch\Setup\Auth\UpdateUserModelTask;
use NckRtl\Launch\Setup\Auth\UpdateUsersMigrationTask;
use NckRtl\Launch\Setup\Cms\ConfigureFilamentAuthRedirectTask;
use NckRtl\Launch\Setup\Cms\RegisterFilamentServiceProviderTask;
use NckRtl\Launch\Setup\SetupApp;
use NckRtl\Launch\Setup\SetupAuth;
use NckRtl\Launch\Setup\SetupCms;
use NckRtl\Launch\Setup\Tasks\Task;
use Symfony\Component\Process\Process;

const USER_MODEL = <<<'PHP'
<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function greeting(): string
    {
        return "Hello {$this->name}";
    }
}
PHP;

const KEYRING_CONFIG = <<<'PHP'
<?php

return [

    'home' => '/dashboard',

    'authenticators_url' => null,

];
PHP;

const APP_ENTRY = <<<'TSX'
import "../css/app.css";

import { createInertiaApp } from "@inertiajs/react";

createInertiaApp({
    layout: (_name) => {
        switch (true) {
            default:
                return null;
        }
    },
});
TSX;

/**
 * Run a callback in a temporary application that holds the given files.
 *
 * @param  array<string, string>  $files
 */
function inApplication(array $files, Closure $callback): void
{
    $filesystem = new Filesystem;
    $original = app()->basePath();
    $path = sys_get_temp_dir().'/launch-keyring-'.uniqid();

    foreach ($files as $file => $contents) {
        $filesystem->ensureDirectoryExists(dirname("{$path}/{$file}"));
        $filesystem->put("{$path}/{$file}", $contents);
    }

    $filesystem->ensureDirectoryExists($path);
    app()->setBasePath($path);

    try {
        $callback($path, $filesystem);
    } finally {
        app()->setBasePath($original);
        $filesystem->deleteDirectory($path);
    }
}

/**
 * @return list<string>
 */
function setupCommand(Task $task, string $method, mixed ...$arguments): array
{
    $process = (new ReflectionMethod($task, $method))->invoke($task, ...$arguments);

    return (new ReflectionProperty(Process::class, 'commandline'))->getValue($process);
}

/**
 * @return list<class-string<Task>>
 */
function setupTasks(object $setup): array
{
    return (new ReflectionProperty($setup, 'tasks'))->getValue($setup);
}

function failingTask(string $task, string $message): Task
{
    $command = Mockery::mock(Command::class);
    $command->shouldReceive('error')->once()->withArgs(fn (string $error): bool => str_contains($error, $message));
    $command->shouldNotReceive('info');

    return new $task(new Filesystem, $command);
}

describe('Keyring packages', function () {
    it('pins the server and browser packages to exactly the same version', function () {
        expect(KeyringPackages::COMPOSER_VERSION)->toBe('0.8.2')
            ->and(KeyringPackages::NODE_VERSION)->toBe(KeyringPackages::COMPOSER_VERSION);

        $composer = new InstallKeyringComposerPackageTask(new Filesystem);
        $node = new InstallKeyringNodePackageTask(new Filesystem);
        $packages = (new ReflectionMethod($node, 'packages'))->invoke($node);

        expect(setupCommand($composer, 'composerProcess'))
            ->toBe(['composer', 'require', 'keyring/keyring:0.8.2', '-W'])
            ->and(setupCommand($node, 'packageInstallProcess', $packages, 'bun'))
            ->toBe(['bun', 'add', '--exact', '@keyringjs/keyring@0.8.2'])
            ->and(setupCommand($node, 'packageInstallProcess', $packages, 'npm'))
            ->toBe(['npm', 'install', '--save-exact', '@keyringjs/keyring@0.8.2']);
    });

    it('does not install the pinned packages again', function () {
        inApplication([
            'composer.json' => '{"require": {"keyring/keyring": "0.8.2"}}',
            'vendor/composer/installed.json' => '{"packages": [{"name": "keyring/keyring", "version": "v0.8.2"}]}',
            'package.json' => '{"dependencies": {"@keyringjs/keyring": "0.8.2"}}',
            'node_modules/@keyringjs/keyring/package.json' => '{"version": "0.8.2"}',
        ], function () {
            $composer = new class(new Filesystem) extends InstallKeyringComposerPackageTask
            {
                protected function composerProcess(): Process
                {
                    throw new LogicException('Composer should not run.');
                }
            };
            $node = new class(new Filesystem) extends InstallKeyringNodePackageTask
            {
                protected function packageInstallProcess(array $packages, string $packageManager): Process
                {
                    throw new LogicException('The package manager should not run.');
                }
            };

            expect($composer->run())->toBeTrue()->and($node->run())->toBeTrue();
        });
    });

    it('publishes Keyring with an optional second factor and every feature the pages need', function () {
        expect(setupCommand(new InstallKeyringTask(new Filesystem), 'installProcess'))->toBe([
            'php', 'artisan', 'keyring:install', '-n',
            '--factor=totp', '--factor=passkeys',
            '--optional-second-factor',
            '--feature=registration', '--feature=reset-passwords', '--feature=email-verification',
            '--feature=update-passwords', '--feature=manage-authenticators', '--feature=devices',
            '--feature=email-changes', '--feature=security-log',
        ]);
    });
});

describe('Keyring setup order', function () {
    it('installs Keyring once, before anything uses it', function () {
        $auth = setupTasks(new SetupAuth(new Filesystem));

        expect(array_slice($auth, 0, 2))->toBe([CheckApplicationTask::class, InstallKeyringComposerPackageTask::class])
            ->and(array_search(UpdateUserModelTask::class, $auth, true))->toBeGreaterThan(1);
    });

    it('shares the auth setup, and only then decides where home is', function (string $setup, string $runsAuth, string $setsHome) {
        $tasks = setupTasks(new $setup(new Filesystem));

        // The login link config names the App class, so it has to exist first.
        expect($tasks[0])->toEndWith('\\CopyAppClassTask')
            ->and($tasks[1])->toBe($runsAuth)
            ->and(array_search($setsHome, $tasks, true))->toBeGreaterThan(1);
    })->with([
        'app' => [SetupApp::class, RunSetupAuthTask::class, ConfigureAppHomeTask::class],
        'filament' => [SetupCms::class, NckRtl\Launch\Setup\Cms\RunSetupAuthTask::class, ConfigureFilamentAuthRedirectTask::class],
    ]);
});

describe('existing authentication', function () {
    it('stops when something else already registers the login route', function () {
        Route::get('/login', fn () => 'login')->name('login');
        Route::getRoutes()->refreshNameLookups();

        inApplication([
            'composer.json' => '{"autoload": {"psr-4": {"App\\\\": "app/"}}}',
            'app/Models/User.php' => USER_MODEL,
        ], function () {
            expect(failingTask(CheckApplicationTask::class, 'already registers a [login] route')->run())->toBeFalse();
        });
    });

    it('accepts the login route of an earlier setup', function () {
        Route::get('/login', fn () => 'login')->name('login');
        Route::getRoutes()->refreshNameLookups();

        inApplication([
            'composer.json' => '{"autoload": {"psr-4": {"App\\\\": "app/"}}, "require": {"keyring/keyring": "0.8.2"}}',
            'app/Models/User.php' => USER_MODEL,
            'vendor/composer/installed.json' => '{"packages": [{"name": "keyring/keyring", "version": "v0.8.2"}]}',
        ], function () {
            expect((new CheckApplicationTask(new Filesystem))->run())->toBeTrue();
        });
    });
});

describe('User model', function () {
    it('adds the trait and verified emails once, and keeps the rest', function () {
        inApplication(['app/Models/User.php' => USER_MODEL], function (string $path, Filesystem $filesystem) {
            $task = new UpdateUserModelTask($filesystem);

            expect($task->run())->toBeTrue();
            $model = $filesystem->get("{$path}/app/Models/User.php");

            expect($model)
                ->toContain('class User extends Authenticatable implements MustVerifyEmail')
                ->toContain("use Database\\Factories\\UserFactory;\nuse Illuminate\\Contracts\\Auth\\MustVerifyEmail;\n")
                ->toContain("use Illuminate\\Notifications\\Notifiable;\nuse Keyring\\Concerns\\HasKeyring;\n")
                ->toContain('    use HasFactory, HasKeyring, Notifiable;')
                ->toContain('return "Hello {$this->name}";')
                ->not->toContain('// use');

            expect($task->run())->toBeTrue()
                ->and($filesystem->get("{$path}/app/Models/User.php"))->toBe($model);
        });
    });

    it('keeps interfaces and traits the model already has', function (string $from, string $to, string $expected) {
        inApplication(['app/Models/User.php' => str_replace($from, $to, USER_MODEL)], function (string $path, Filesystem $filesystem) use ($expected) {
            expect((new UpdateUserModelTask($filesystem))->run())->toBeTrue()
                ->and($filesystem->get("{$path}/app/Models/User.php"))->toContain($expected);
        });
    })->with([
        'interface' => ['extends Authenticatable', 'extends Authenticatable implements \JsonSerializable', 'implements \JsonSerializable, MustVerifyEmail'],
        'no traits' => ["    /** @use HasFactory<UserFactory> */\n    use HasFactory, Notifiable;\n", '', "{\n    use HasKeyring;\n"],
    ]);

    it('stops at a model it does not recognise, and leaves it alone', function (string $from, string $to) {
        $model = str_replace($from, $to, USER_MODEL);

        inApplication(['app/Models/User.php' => $model], function (string $path, Filesystem $filesystem) use ($model) {
            expect(failingTask(UpdateUserModelTask::class, 'Could not adapt')->run())->toBeFalse()
                ->and($filesystem->get("{$path}/app/Models/User.php"))->toBe($model);
        });
    })->with([
        'another parent' => ['extends Authenticatable', 'extends Member'],
        'another class' => ['class User', 'class Account'],
        'a taken name' => ['use Illuminate\Notifications\Notifiable;', "use Illuminate\Notifications\Notifiable;\nuse Acme\HasKeyring;"],
    ]);

    it('stops without a model', function () {
        inApplication([], function () {
            expect(failingTask(UpdateUserModelTask::class, 'User model not found')->run())->toBeFalse();
        });
    });
});

it('stops without the users migration', function () {
    inApplication([], function () {
        expect(failingTask(UpdateUsersMigrationTask::class, 'Users migration not found')->run())->toBeFalse();
    });
});

describe('Keyring config', function () {
    it('links Keyring emails to the security page', function () {
        inApplication(['config/keyring.php' => KEYRING_CONFIG], function (string $path, Filesystem $filesystem) {
            $task = new ConfigureKeyringTask($filesystem);

            expect($task->run())->toBeTrue()->and($task->run())->toBeTrue()
                ->and($filesystem->get("{$path}/config/keyring.php"))
                ->toBe(str_replace("'authenticators_url' => null", "'authenticators_url' => '/settings/security'", KEYRING_CONFIG));
        });
    });

    it('makes the panel home only without a dashboard', function () {
        inApplication(['config/keyring.php' => KEYRING_CONFIG], function (string $path, Filesystem $filesystem) {
            $filament = new ConfigureFilamentAuthRedirectTask($filesystem);
            $home = fn (): string => (require "{$path}/config/keyring.php")['home'];

            expect($filament->run())->toBeTrue()->and($home())->toBe('/admin')
                ->and($filament->run())->toBeTrue()->and($home())->toBe('/admin');

            $filesystem->ensureDirectoryExists("{$path}/app/Http/Controllers");
            $filesystem->put("{$path}/app/Http/Controllers/DashboardController.php", '<?php');

            expect((new ConfigureAppHomeTask($filesystem))->run())->toBeTrue()->and($home())->toBe('/dashboard')
                ->and($filament->run())->toBeTrue()->and($home())->toBe('/dashboard');
        });
    });

    it('keeps a home the application chose', function () {
        inApplication(['config/keyring.php' => str_replace('/dashboard', '/projects', KEYRING_CONFIG)], function (string $path, Filesystem $filesystem) {
            expect((new ConfigureFilamentAuthRedirectTask($filesystem))->run())->toBeTrue()
                ->and((new ConfigureAppHomeTask($filesystem))->run())->toBeTrue()
                ->and((require "{$path}/config/keyring.php")['home'])->toBe('/projects');
        });
    });

    it('stops when an option is missing', function () {
        inApplication(['config/keyring.php' => '<?php return [];'], function () {
            expect(failingTask(ConfigureKeyringTask::class, '[authenticators_url]')->run())->toBeFalse()
                ->and(failingTask(ConfigureFilamentAuthRedirectTask::class, '[home]')->run())->toBeFalse();
        });
    });
});

describe('providers', function () {
    it('registers the panel provider once and keeps later formatting', function () {
        inApplication(['bootstrap/providers.php' => "<?php\n\nreturn [\n    App\\Providers\\AppServiceProvider::class,\n];\n"], function (string $path, Filesystem $filesystem) {
            $task = new RegisterFilamentServiceProviderTask($filesystem);
            $file = "{$path}/bootstrap/providers.php";

            expect($task->run())->toBeTrue()
                ->and(require $file)->toBe(['App\\Providers\\AppServiceProvider', 'App\\Providers\\Filament\\AdminPanelProvider']);

            $formatted = "<?php\n\nuse App\\Providers\\Filament\\AdminPanelProvider;\n\nreturn [AdminPanelProvider::class];\n";
            $filesystem->put($file, $formatted);

            expect($task->run())->toBeTrue()->and($filesystem->get($file))->toBe($formatted);
        });
    });
});

describe('page layouts', function () {
    it('maps the generated pages to their layouts once', function () {
        inApplication(['resources/js/app.tsx' => APP_ENTRY], function (string $path, Filesystem $filesystem) {
            $tasks = [new ConfigureAuthFrontendBootstrapTask($filesystem), new ConfigureAppFrontendBootstrapTask($filesystem)];
            $run = function () use ($tasks, $path, $filesystem): string {
                foreach ($tasks as $task) {
                    expect($task->run())->toBeTrue();
                }

                return $filesystem->get("{$path}/resources/js/app.tsx");
            };

            $entry = $run();

            expect($entry)
                ->toContain('import AuthLayout from "@/components/auth-layout";')
                ->toContain("case _name.startsWith(\"auth/\"):\n                return AuthLayout;")
                ->toContain("case _name.startsWith(\"settings/\"):\n                return [SignedInLayout, SettingsLayout];")
                ->toContain("case _name === \"Dashboard\":\n                return SignedInLayout;")
                ->not->toContain('AppLayout')
                ->and(substr_count($entry, 'import SignedInLayout'))->toBe(1)
                ->and($run())->toBe($entry);
        });
    });

    it('stops at an entry file it cannot adapt', function () {
        inApplication(['resources/js/app.tsx' => 'createInertiaApp({});'], function () {
            expect(failingTask(ConfigureAuthFrontendBootstrapTask::class, 'Could not adapt resources/js/app.tsx')->run())->toBeFalse();
        });
    });
});

describe('sensitive actions', function () {
    it('sends every one of them through the confirmation provider', function (string $item) {
        $contents = json_decode(
            (string) file_get_contents(dirname(__DIR__, 2)."/resources/registry/{$item}.json"),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        )['files'][0]['content'];

        expect($contents)
            ->toContain('useConfirmedAction()')
            ->not->toMatch('/router\.(post|put|patch|delete)\(|<Form|useForm|fetch\(/');
    })->with([
        'add-authenticator-app', 'add-passkey', 'authenticator-item', 'recovery-codes',
        'update-password', 'update-email', 'delete-user',
    ]);
});

it('has no trace of the authentication packages Keyring replaced', function () {
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    $legacy = '#fortify|laravel[/\\\\]+passkeys|laravel-tfa-confirmation|TfaConfirmation|two_factor_|/two-factor|passkey\.(store|destroy|registration)#i';
    $found = [];

    foreach (['src', 'resources/stubs', 'resources/registry', 'resources/boost'] as $directory) {
        foreach ((new Filesystem)->allFiles("{$root}/{$directory}") as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            // Filament's own published assets.
            if (str_starts_with($path, "{$root}/resources/stubs/cms/public/")) {
                continue;
            }

            if (preg_match($legacy, $path.$file->getContents(), $match) === 1) {
                $found[] = "{$path}: {$match[0]}";
            }
        }
    }

    expect($found)->toBe([]);
});
