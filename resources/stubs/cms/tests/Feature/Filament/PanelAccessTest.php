<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Keyring\Sessions\Sessions;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class PanelAccessTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Elsewhere, Filament only lets in users your own FilamentUser policy allows.
        config(['app.env' => 'local', 'inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_guests_sign_in_on_the_shared_login_page(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_the_panel_is_home_without_a_dashboard(): void
    {
        if (Route::has('dashboard')) {
            $this->markTestSkipped('This application has a dashboard, which is its home.');
        }

        $this->assertSame('/admin', config('keyring.home'));
        $this->login()->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    public function test_an_inertia_login_loads_the_panel_in_full(): void
    {
        $this->get('/admin/users')->assertRedirect(route('login'));

        $this->login(['X-Inertia' => 'true'])
            ->assertConflict()
            ->assertHeader('X-Inertia-Location', url('/admin/users'));
    }

    public function test_an_inertia_login_to_a_react_page_stays_an_inertia_visit(): void
    {
        $this->get('/settings/profile')->assertRedirect(route('login'));

        $this->login(['X-Inertia' => 'true'])->assertRedirect(url('/settings/profile'));
    }

    public function test_a_json_login_is_answered_with_json(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));

        $this->login(['Accept' => 'application/json'])
            ->assertOk()
            ->assertJson(['status' => 'authenticated', 'redirect' => url('/admin')]);
    }

    public function test_a_revoked_session_can_not_open_the_panel(): void
    {
        $user = User::factory()->create();
        $this->login(user: $user);
        $this->get('/admin')->assertOk();

        app(Sessions::class)->signOutEverywhere($user);

        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_panel_stays_open_after_changing_the_password(): void
    {
        $user = User::factory()->create();
        $this->login(user: $user);
        $this->get('/admin')->assertOk();

        $this->putJson('/user/password', [
            'current_password' => 'password',
            'password' => 'seven purple kettles hum',
            'password_confirmation' => 'seven purple kettles hum',
        ])->assertOk();

        $this->get('/admin')->assertOk();
    }

    public function test_the_panel_checks_the_session_before_password_holds(): void
    {
        $middleware = array_values(array_intersect(
            Route::getRoutes()->getByName('filament.admin.pages.dashboard')?->gatherMiddleware() ?? [],
            ['keyring.session', 'keyring.password'],
        ));

        $this->assertSame(['keyring.session', 'keyring.password'], $middleware);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function login(array $headers = [], ?User $user = null): TestResponse
    {
        $user ??= User::factory()->create();

        return $this->post('/login', ['email' => $user->email, 'password' => 'password'], $headers);
    }
}
