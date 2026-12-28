## Launch Laravel

Launch Laravel scaffolds React applications built from `nckrtl/launch-starter-kit`.

### Choose a setup

| Goal | Command |
| --- | --- |
| Add authentication, dashboard, and account settings | `php artisan launch:setup app` |
| Add authentication and a Filament admin panel | `php artisan launch:setup filament` |
| Add JSON translations and React i18n | `php artisan launch:setup multilanguage` |

These are the only public setup names. Authentication is composed internally by the app and Filament setups.

### Application setup

@verbatim
<code-snippet name="Scaffold the React application" lang="bash">
npm install
php artisan launch:setup app
php artisan migrate
npm run build
</code-snippet>
@endverbatim

The app setup installs Keyring authentication (passwords, passkeys, authenticator apps and recovery codes), login links, React authentication pages, dashboard and settings pages, controllers, and feature tests.

The app setup adds the `dashboard` route to `routes/web.php` and writes the settings routes to `routes/settings.php`. Declare new routes in these route files and give each route a dotted name, such as `settings.profile.edit`.

### Filament setup

@verbatim
<code-snippet name="Scaffold Filament" lang="bash">
npm install
php artisan launch:setup filament
php artisan migrate
php artisan make:filament-user
npm run build
</code-snippet>
@endverbatim

The Filament setup includes the same Keyring authentication and React account settings, the Filament 5 panel provider, user management, and profile editing. Its home page is `/admin` unless the application has a dashboard.

- `make:filament-user` leaves the address unverified, and unverified users can't sign in. Verify it with `markEmailAsVerified()`.
- Outside the `local` environment, the `User` model needs a `FilamentUser` policy of its own. Never write one that allows everyone.

### Authentication

Keyring is the only authentication stack. Its documentation is in `vendor/keyring/keyring/docs`.

- Put `keyring.fresh:15m` on routes that make sensitive changes, and `keyring.owner:15m` on routes that only end access. Use `keyring:aal2` only where a second factor is demanded: users with only a password get a 403.
- Send requests to those routes from React with `useConfirmedAction()` from `@/components/action-confirmation-provider`. It asks the user to confirm in a dialog and retries the request once. An Inertia form would lose its body.
- Never write `email` or `password` on a user directly. Email changes go through `POST /user/email`, and password changes through `PUT /user/password`.
- The security settings page lists and ends sessions and devices through Keyring's `/user/sessions` and `/user/devices` routes. Don't add controllers or tables for them.
- Run a queue worker for security emails, and Laravel's scheduler for Keyring's daily pruning.
- An application that uses another authentication package can't be converted by running a setup.

### Multilanguage setup

@verbatim
<code-snippet name="Enable Launch i18n" lang="bash">
php artisan launch:setup multilanguage
npm run build
</code-snippet>
@endverbatim

This creates `lang/en.json`, `lang/nl.json`, and `resources/js/pages/TranslationExample.tsx`, and enables `i18n` in `vite.config.ts`.

### Verification

After scaffolding, run the setup a second time to check idempotency, then run migrations, application tests, and the production frontend build.

### Strict defaults

The package enables strict runtime defaults through `config/launch-laravel.php`:

- strict Eloquent models and automatic relationship eager loading;
- immutable dates and aggressive Vite prefetching;
- HTTPS, safe database commands, and strong password defaults in production;
- blocked stray HTTP requests and faked sleep during tests.

Always add `declare(strict_types=1);` to PHP files. Assign the result of date operations instead of mutating dates, and fake external HTTP requests in tests.

To opt out of a default, publish the package configuration and set the relevant `launch-laravel.defaults` value to `false`.
