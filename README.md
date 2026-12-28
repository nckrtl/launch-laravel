# Launch Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/nckrtl/launch-laravel.svg?style=flat-square)](https://packagist.org/packages/nckrtl/launch-laravel)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/nckrtl/launch-laravel/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/nckrtl/launch-laravel/actions/workflows/run-tests.yml)
[![Total Downloads](https://img.shields.io/packagist/dt/nckrtl/launch-laravel.svg?style=flat-square)](https://packagist.org/packages/nckrtl/launch-laravel)

React, authentication, Filament, and localization scaffolding for the [Launch React starterkit](https://github.com/nckrtl/launch-starter-kit).

## Requirements

- PHP 8.5 or newer, with the `sodium`, `openssl` and `iconv` extensions
- Laravel 13.46 or newer
- Node.js with npm, or Bun
- A Launch React starterkit application

## Installation

```bash
composer require nckrtl/launch-laravel
```

## Setups

The package exposes three setup commands:

| Command | Installs |
| --- | --- |
| `php artisan launch:setup app` | [Keyring](https://keyringauth.com) authentication with passkeys, authenticator apps and recovery codes, a dashboard, account settings, and the React application shell |
| `php artisan launch:setup filament` | The same authentication and account settings, plus a Filament 5 admin panel with user management |
| `php artisan launch:setup multilanguage` | JSON translations, a React example page, and Launch Vite i18n configuration |

The React scaffold registry is bundled with this package, so setup does not depend on a local `launch-ui` checkout.

### Application setup

```bash
npm install
php artisan launch:setup app
php artisan migrate
npm run build
```

The generated application includes login and registration, password reset, email verification, passkeys, authenticator apps, recovery codes, session and device management, dashboard and account settings pages, controllers, Wayfinder imports, and feature tests. The setup adds the dashboard route to `routes/web.php` and writes the settings routes to `routes/settings.php`. Routes use conventional names, such as `dashboard` and `settings.profile.edit`.

### Filament setup

```bash
npm install
php artisan launch:setup filament
php artisan migrate
php artisan make:filament-user
npm run build
```

Users sign in on the shared React login page, and `/admin` is the home page. If the application scaffold already provides a dashboard, that stays home.

- **The first user.** Nobody can sign in before their email address is verified, and `make:filament-user` doesn't verify it. Follow the link from "Forgot your password?", or mark the address as verified yourself:

  ```bash
  php artisan tinker --execute "App\Models\User::where('email', 'you@example.com')->first()->markEmailAsVerified();"
  ```

- **Who may open the panel.** Outside the `local` environment, Filament refuses everyone until your `User` model implements `Filament\Models\Contracts\FilamentUser`. Write a `canAccessPanel()` that fits your application. The setup doesn't generate one, because allowing everyone would open the panel to anyone who registers.
- **Account settings.** The panel's profile page keeps the name and appearance. It links to the shared `/settings/profile` and `/settings/security` pages for the email address, password, sign-in methods, sessions and devices.
- **User management.** Admins create users, send password reset links, and reset a lost authenticator app or passkey, which signs that user out everywhere. Changing someone's email address asks them to verify the new one.

### Multilanguage setup

```bash
php artisan launch:setup multilanguage
npm run build
```

This creates `lang/en.json`, `lang/nl.json`, and `resources/js/pages/TranslationExample.tsx`, then enables `i18n` in `vite.config.ts`.

All setups are safe to run again. A setup stops with an error when it finds a file it can't adapt.

## Authentication

The app and filament setups install `keyring/keyring` and `@keyringjs/keyring`, both pinned to exactly 0.8.2, as the only authentication stack. After installing, Keyring's documentation is in `vendor/keyring/keyring/docs`.

### Before you deploy

- **Mail.** New users sign in once they have followed the link we email them.
- **Queue worker.** Security emails are queued, so run `php artisan queue:work` unless your queue connection is `sync`.
- **Scheduler.** Run `php artisan schedule:run` every minute. Keyring prunes its security log and old sessions daily.
- **`APP_URL`.** Set it to the address users visit. Emailed links use it, and passkeys only work on that origin.

### What users see

- A second factor is optional. A password needs 15 characters by itself, or 8 beside a second factor the account has had for 7 days.
- Registering gives the same answer whether or not an address has an account.
- A new sign-in method counts as established after 7 days. Until then, the older ones can't be removed, renamed or replaced.
- Recovery codes are shown once and each works once.
- A new email address takes effect after it has been confirmed.
- The security page lists active sessions and the devices they signed in from. Users can end one session, end all others, or forget a device, which also ends its sessions. Ending the current session or device goes to the login page.
- Devices show a location only when you set a locator, as Keyring's `docs/devices-and-sessions.md` describes.

### Confirming sensitive actions

| Middleware | Use it for |
| --- | --- |
| `keyring.fresh:15m` | Sensitive changes, such as deleting an account |
| `keyring.owner:15m` | Ending access, such as signing out other devices |
| `keyring:aal2` | Routes that demand a session with a second factor. Users who only have a password get a 403 |

Page visits that need a confirmation go to `/confirm`. Requests from a page are confirmed in a dialog. Send them with `useConfirmedAction()` instead of an Inertia form, which would be redirected and lose its body:

```tsx
import { useConfirmedAction } from "@/components/action-confirmation-provider";
import { destroy } from "@/routes/projects";

const action = useConfirmedAction();
const answer = await action.run(destroy(project.id));
```

`answer` is `null` when it didn't happen, with the reason in `action.errors` or `action.error`.

Login links only work in the `local` environment, and their sessions still have to confirm sensitive actions.

### Content security policy

The generated React pages work with `CSP_ENABLED=true` and server-side rendering, without `unsafe-eval`. Filament's own panel doesn't, so its routes send no policy.

### Applications that use Fortify

Running a setup again does not convert an application that uses Fortify, including one scaffolded by launch-laravel 0.3. The setup stops when it finds another `login` route. To convert such an application yourself, follow `docs/upgrading-from-fortify.md` in the Keyring package, or stay on launch-laravel 0.3.

## Development

```bash
composer test
composer analyse
composer format -- --test
composer validate --strict
```

The integration workflow also runs every public setup twice against the current Launch React starterkit, and builds and tests the resulting application.

Every push to `main` that passes is released as the next patch of the line in `RELEASE_LINE` in `.github/workflows/run-tests.yml`. Change that line to start a new minor version.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release history.

## Security

Report vulnerabilities through the repository's [security policy](../../security/policy).

## License

The MIT License. See [LICENSE.md](LICENSE.md).
