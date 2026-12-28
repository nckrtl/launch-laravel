# Launch Laravel Package

Laravel 13 scaffolding for the React-based [Launch starterkit](https://github.com/nckrtl/launch-starter-kit).

## Public API

Only these setup commands are public:

| Command | Setup class |
| --- | --- |
| `php artisan launch:setup app` | `SetupApp` |
| `php artisan launch:setup filament` | `SetupFilament` |
| `php artisan launch:setup multilanguage` | `SetupMultilanguage` |

`SetupAuth` and `SetupCms` are internal composition classes. Add a setup to `SetupCommand::SETUPS` only when it is intentionally part of the public API.

## Architecture

- `src/Commands/SetupCommand.php` resolves the public setup name.
- `src/Setup/Setup.php` runs each setup's ordered task list and stops on the first failure.
- `src/Setup/{App,Auth,Cms,MultiLanguage}/` contains small, idempotent tasks.
- `SetupAuth` installs Keyring and the shared React account settings for both the app and Filament setups. The app setup adds the dashboard, the Filament setup adds the panel.
- `resources/stubs/` contains backend and configuration files copied into host applications.
- `resources/registry/` is the package-owned, self-contained shadcn registry used for React scaffolding.
- `tests/Feature/` covers setup composition, file transformations, registry behavior, and package booting.

Keep tasks idempotent. Check before modifying or registering files, return `false` with a useful error when work cannot complete, and preserve a host application's unrelated content.

## Authentication

Keyring is the only authentication stack. Its docs and source are in a generated application's `vendor/keyring/keyring`.

- `src/Setup/Auth/KeyringPackages.php` pins `keyring/keyring` and `@keyringjs/keyring` to the same exact version. Upgrade them together.
- Put `keyring.fresh:15m` on sensitive changes, `keyring.owner:15m` on routes that only end access, and `keyring:aal2` only on routes that demand a second factor: users with only a password get a 403 there.
- Send sensitive requests from React with `useConfirmedAction()`, which confirms in a dialog and retries once. Never send them as Inertia visits.
- Email addresses change through Keyring's `POST` and `DELETE /user/email`. Admin tooling uses `Keyring::withoutProtection()` with a reason.
- `$user->keyring` runs queries, so use `withExists()` on `authenticators` in lists.
- Generated applications need a queue worker and Laravel's scheduler. The README covers both, and says that converting a Fortify application isn't supported.
- `config('keyring.home')` is `/dashboard` when the application has a `DashboardController`, and `/admin` with Filament alone.
- Base UI's `Button` defaults to `type="button"`, so give submit buttons `type="submit"`.

## Project conventions

- Add `declare(strict_types=1);` to PHP files.
- Follow Laravel conventions and use explicit types.
- Declare generated routes in Laravel route files with dotted names, such as `settings.profile.edit`. Do not add route attributes to controllers. Use Wayfinder action helpers in React files.
- Keep React output compatible with React 19, Inertia 3, Tailwind CSS 4, Base UI, and VitePlus.
- Do not add Vue stubs or depend on an unpublished local `launch-ui` registry.
- Keep the public command surface and README synchronized.

## Verification

Run the package checks before pushing:

```bash
composer test
composer analyse
composer format -- --test
composer validate --strict
```

For scaffold changes, also run the affected public setup twice in a clean `launch-starter-kit` checkout, then run its migrations, tests, and production build.

## Release workflow

Pushing to `main` runs the test matrix. Once it passes, `.github/workflows/run-tests.yml` tags and releases the next patch of the line declared in its `RELEASE_LINE`, starting at `.0`. Change `RELEASE_LINE` in the pull request that starts a new minor version. After that workflow succeeds on `main`, `.github/workflows/update-changelog.yml` reads the published release notes and updates `CHANGELOG.md`; it can also be dispatched manually for recovery. Do not create a competing manual tag for a normal release.

Integration tests require the `GH_PAT` repository secret to check out the private React starterkit.
