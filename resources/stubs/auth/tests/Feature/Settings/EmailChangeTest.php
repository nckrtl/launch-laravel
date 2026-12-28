<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Changes\EmailChanges;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class EmailChangeTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
        Notification::fake();

        $this->user = User::factory()->create(['email' => 'old@example.com']);
        $this->actingAs($this->user);
    }

    public function test_changing_the_email_address_has_to_be_confirmed(): void
    {
        $this->postJson('/user/email', ['email' => 'new@example.com'])->assertStatus(423);

        $this->assertNull(app(EmailChanges::class)->pending($this->user));
    }

    public function test_a_new_address_waits_until_it_is_confirmed(): void
    {
        $this->freshAt(now());
        $this->postJson('/user/email', ['email' => 'new@example.com'])
            ->assertOk()
            ->assertJson(['status' => 'email-change-requested']);

        $this->assertSame('old@example.com', $this->user->refresh()->email);
        $this->get('/settings/profile')->assertInertia(fn (Assert $page) => $page
            ->where('pendingEmail.email', 'new@example.com')
            ->where('pendingEmail.confirmed', false)
            ->where('pendingEmail.needsCurrentConfirmation', true));
    }

    public function test_a_pending_change_can_be_cancelled(): void
    {
        $this->freshAt(now());
        $this->postJson('/user/email', ['email' => 'new@example.com'])->assertOk();

        $this->freshAt(now()->subHour());
        $this->deleteJson('/user/email')->assertStatus(423);
        $this->assertNotNull(app(EmailChanges::class)->pending($this->user));

        $this->freshAt(now());
        $this->deleteJson('/user/email')
            ->assertOk()
            ->assertJson(['status' => 'email-change-cancelled']);

        $this->assertNull(app(EmailChanges::class)->pending($this->user));
        $this->assertSame('old@example.com', $this->user->refresh()->email);
    }
}
