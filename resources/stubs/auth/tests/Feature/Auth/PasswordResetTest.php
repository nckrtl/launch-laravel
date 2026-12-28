<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use {{namespace}}Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
        Notification::fake();
    }

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/forgot-password'));
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $this->get(route('password.reset', ['token' => $this->requestToken($user), 'email' => $user->email]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/reset-password')
                ->where('email', $user->email));
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        $user = User::factory()->create();
        $password = 'seven purple kettles hum';

        $this->post('/reset-password', [
            'token' => $this->requestToken($user),
            'email' => $user->email,
            'password' => $password,
            'password_confirmation' => $password,
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        // The second factor still applies, so a reset doesn't sign anyone in.
        $this->assertGuest();
        $this->assertTrue(Hash::check($password, (string) $user->fresh()?->password));
    }

    private function requestToken(User $user): string
    {
        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', 'reset-link-sent');

        $token = '';

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        return $token;
    }
}
