<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use {{namespace}}Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_unverified_users_can_not_sign_in(): void
    {
        $this->signIn(User::factory()->unverified()->create());

        $this->assertGuest();
    }

    public function test_following_the_link_and_signing_in_verifies_the_address(): void
    {
        $user = User::factory()->unverified()->create();
        Event::fake([Verified::class]);

        $this->get($this->verificationUrl($user, $user->email))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'sign-in-to-verify');

        // Opening the link, as a mail scanner does, proves nothing yet.
        $this->assertFalse($user->fresh()?->hasVerifiedEmail());

        $this->signIn($user);

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()?->hasVerifiedEmail());
        Event::assertDispatched(Verified::class);
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($user, 'wrong@example.com'));
        $this->signIn($user);

        $this->assertGuest();
        $this->assertFalse($user->fresh()?->hasVerifiedEmail());
    }

    private function signIn(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    }

    private function verificationUrl(User $user, string $email): string
    {
        // Keyring's links are signed without the host.
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($email)],
            absolute: false,
        );
    }
}
