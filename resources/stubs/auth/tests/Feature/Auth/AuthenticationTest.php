<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Models\Authenticator;
use Keyring\Testing\InteractsWithKeyring;
use Keyring\Testing\VirtualAuthenticator;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/login')
                ->where('canResetPassword', true)
                ->where('canRegister', true));
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(config('keyring.home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_json_logins_are_answered_with_json(): void
    {
        $user = User::factory()->create();

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJson(['status' => 'authenticated', 'redirect' => url(config('keyring.home'))]);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);

        $this->assertGuest();
        $this->assertTrue($this->sessionErrors()->has('email'));
    }

    public function test_users_with_an_authenticator_app_are_asked_for_its_code(): void
    {
        $user = User::factory()->create();
        $app = Authenticator::factory()->totp()->established()->for($user, 'authenticatable')->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('keyring.login.challenge'));

        $this->assertGuest();

        $this->get(route('keyring.login.challenge'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/challenge')
                ->where('factor', 'totp'));

        $this->post(route('keyring.login.verify', 'totp'), ['code' => $this->totpCode($app)])
            ->assertRedirect(config('keyring.home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_sign_in_with_a_passkey(): void
    {
        $user = User::factory()->create();
        $key = new VirtualAuthenticator;

        $this->actingAs($user)->freshAt(now());
        $options = $this->postJson(route('keyring.authenticators.store', 'passkey'), ['password' => 'password'])
            ->json('enrollment.options');
        $this->postJson(route('keyring.authenticators.confirm', 'passkey'), ['credential' => $key->register($options)])
            ->assertOk();
        $this->post('/logout');
        $this->assertGuest();

        $options = $this->getJson(route('keyring.login.options', 'passkey'))->json('options');
        $this->post(route('keyring.login.factor', 'passkey'), ['credential' => $key->assert($options)])
            ->assertRedirect(config('keyring.home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_logout(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }
}
