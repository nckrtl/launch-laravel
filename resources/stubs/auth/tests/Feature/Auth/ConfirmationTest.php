<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Models\Authenticator;
use Keyring\Testing\InteractsWithKeyring;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConfirmationTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();

        foreach (['keyring.fresh:15m', 'keyring.owner:15m', 'keyring:aal2'] as $middleware) {
            Route::middleware(['web', 'auth', $middleware])
                ->any('/_test/'.str_replace(['.', ':'], '-', $middleware), fn () => response()->json(['ok' => true]));
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function confirmableRoutes(): array
    {
        return [
            'a change' => ['/_test/keyring-fresh-15m'],
            'ending access' => ['/_test/keyring-owner-15m'],
        ];
    }

    #[DataProvider('confirmableRoutes')]
    public function test_users_with_only_a_password_confirm_with_it(string $url): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson($url)->assertStatus(423)->assertJson(['page' => 'confirm']);

        $this->postJson(route('keyring.confirm.verify', 'password'), ['password' => 'wrong-password'])
            ->assertUnprocessable();
        $this->postJson($url)->assertStatus(423);

        $this->postJson(route('keyring.confirm.verify', 'password'), ['password' => 'password'])
            ->assertOk()
            ->assertJson(['status' => 'authenticated']);
        $this->postJson($url)->assertOk()->assertJson(['ok' => true]);
    }

    #[DataProvider('confirmableRoutes')]
    public function test_a_confirmation_lasts_fifteen_minutes(string $url): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->freshAt(now()->subMinutes(14));
        $this->postJson($url)->assertOk();

        $this->actingAs($user)->freshAt(now()->subMinutes(16));
        $this->postJson($url)->assertStatus(423);
    }

    public function test_users_with_only_a_password_can_not_reach_mfa_routes(): void
    {
        $this->actingAs(User::factory()->create())->freshAt(now());

        $this->getJson('/_test/keyring-aal2')->assertForbidden();
        $this->get('/_test/keyring-aal2')->assertForbidden();
    }

    public function test_users_with_a_second_factor_confirm_with_both(): void
    {
        $user = User::factory()->create();
        $app = Authenticator::factory()->totp()->established()->for($user, 'authenticatable')->create();
        $this->actingAs($user);

        $this->postJson('/_test/keyring-fresh-15m')->assertStatus(423);
        $this->postJson(route('keyring.confirm.verify', 'totp'), ['code' => $this->totpCode($app)])
            ->assertAccepted()
            ->assertJson(['page' => 'confirm']);
        $this->postJson('/_test/keyring-fresh-15m')->assertStatus(423);
        $this->postJson(route('keyring.confirm.verify', 'password'), ['password' => 'password'])->assertOk();

        $this->postJson('/_test/keyring-fresh-15m')->assertOk();
    }

    public function test_navigations_land_on_the_confirm_page_and_carry_on(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/_test/keyring-fresh-15m')->assertRedirect(route('keyring.confirm.challenge'));

        $this->get(route('keyring.confirm.challenge'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/confirm')
                ->where('purpose', 'confirm')
                ->where('factor', 'password'));

        $this->post(route('keyring.confirm.verify', 'password'), ['password' => 'password'])
            ->assertRedirect(url('/_test/keyring-fresh-15m'));
    }

    public function test_login_links_only_work_locally(): void
    {
        $user = User::factory()->create();

        $this->post(route('loginLinkLogin'), ['key' => $user->id])->assertServerError();

        $this->assertGuest();
    }

    public function test_a_login_link_session_still_has_to_confirm(): void
    {
        $user = User::factory()->create();
        config(['login-link.allowed_environments' => ['testing']]);

        $this->post(route('loginLinkLogin'), ['key' => $user->id])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        $this->postJson('/_test/keyring-fresh-15m')->assertStatus(423);
        $this->deleteJson('/settings/profile')->assertStatus(423);
        $this->assertModelExists($user);
    }
}
