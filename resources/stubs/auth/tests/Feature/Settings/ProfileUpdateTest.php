<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Exceptions\ProtectedAttributeException;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/profile')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/profile')
                ->where('pendingEmail', null));
    }

    public function test_appearance_page_is_displayed(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/appearance')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('settings/appearance'));
    }

    public function test_name_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/settings/profile', ['name' => 'Test User'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $this->assertSame('Test User', $user->refresh()->name);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_email_can_not_be_written_directly(): void
    {
        $user = User::factory()->create(['name' => 'Before', 'email' => 'before@example.com']);

        $this->actingAs($user)
            ->patch('/settings/profile', ['name' => 'After', 'email' => 'after@example.com'])
            ->assertSessionHasErrors('email');

        $user->refresh();
        $this->assertSame('Before', $user->name);
        $this->assertSame('before@example.com', $user->email);

        $this->expectException(ProtectedAttributeException::class);
        $user->update(['email' => 'after@example.com']);
    }
}
