<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use {{namespace}}Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    private const string PASSWORD = 'seven purple kettles hum';

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
        Notification::fake();
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/register'));
    }

    public function test_new_users_are_asked_to_verify_their_address(): void
    {
        $this->register('new@example.com')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'registration-received');

        $this->assertGuest();

        $user = User::query()->where('email', 'new@example.com')->sole();

        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registering_does_not_reveal_who_has_an_account(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->register('taken@example.com')
            ->assertRedirect(route('login'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'registration-received');

        $this->assertSame(1, User::query()->count());
    }

    public function test_short_passwords_are_refused(): void
    {
        $this->register('new@example.com', 'fourteen-chars')->assertSessionHasErrors('password');

        $this->assertSame(0, User::query()->count());
    }

    private function register(string $email, string $password = self::PASSWORD): TestResponse
    {
        return $this->post('/register', [
            'name' => 'Grace Hopper',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }
}
