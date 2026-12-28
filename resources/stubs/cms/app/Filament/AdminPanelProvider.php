<?php

declare(strict_types=1);

namespace {{namespace}}Providers\Filament;

use {{namespace}}Filament\Pages\Auth\EditProfile;
use {{namespace}}Http\Middleware\AuthenticateFilament;
use {{namespace}}Http\Responses\PanelLoginResponse;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Keyring\Contracts\Responses\AuthenticatedResponse;
use Keyring\Facades\Keyring;

class AdminPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        Keyring::respondWith(AuthenticatedResponse::class, PanelLoginResponse::class);
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->profile(EditProfile::class, isSimple: false)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                Widgets\AccountWidget::class,
                Widgets\FilamentInfoWidget::class,
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => Blade::render('@livewireStyles'),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): string => Blade::render('@livewireScripts'),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                // Panel routes aren't in the web group, where Keyring adds these
                // itself. They replace Filament's AuthenticateSession, which signs
                // the user out of the panel after they change their own password.
                'keyring.session',
                'keyring.password',
            ])
            ->authMiddleware([
                AuthenticateFilament::class,
            ])
            ->spa()
            // The account settings are React pages, so links to them load in full.
            ->spaUrlExceptions(fn (): array => [url('/settings/*')]);
    }
}
