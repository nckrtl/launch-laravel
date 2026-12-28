<?php

declare(strict_types=1);

namespace {{namespace}}Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Middleware;
use Keyring\Facades\Keyring;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $home = config('keyring.home');

        $data = [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'timezone' => config('app.timezone'),
                'locale' => config('app.locale'),
            ],
            'location' => [
                'current' => $request->url(),
                'previous' => $request->headers->get('referer'),
            ],
            'auth' => [
                'user' => $request->user(),
            ],
            // What Keyring just did, such as a confirmed email address.
            'statusMessage' => fn (): ?string => Keyring::statusMessage($request->session()->get('status')),
            'navigation' => [
                'app' => [
                    'default' => $home,
                    'logout' => '/logout',
                    'settings' => '/settings/profile',
                    'main' => [
                        'items' => [
                            [
                                'title' => 'Dashboard',
                                'href' => $home,
                                'icon' => 'lucide:layout-grid',
                                // Without a dashboard page, home isn't an Inertia page.
                                'external' => ! Route::has('dashboard'),
                            ],
                        ],
                    ],
                    'footer' => [
                        'items' => [
                            [
                                'title' => 'GitHub Repo',
                                'href' => 'https://github.com/laravel/react-starter-kit',
                                'icon' => 'GitHub',
                            ],
                        ],
                    ],
                    'user' => [
                        'items' => [
                            [
                                'title' => 'Settings',
                                'href' => '/settings/profile',
                                'icon' => 'Cog',
                            ],
                            [
                                'title' => 'Logout',
                                'href' => '/logout',
                                'method' => 'post',
                                'icon' => 'Logout',
                            ],
                        ],
                    ],
                ],
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];

        return $data;
    }
}
