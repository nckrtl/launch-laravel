<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Keyring\Models\Authenticator;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    public function test_deleting_an_account_has_to_be_confirmed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->freshAt(now()->subHour());
        $this->deleteJson('/settings/profile')->assertStatus(423);

        $this->assertModelExists($user);
        $this->assertAuthenticated();
    }

    public function test_users_can_delete_their_account_after_confirming(): void
    {
        $user = User::factory()->create();
        Authenticator::factory()->emailCode()->for($user, 'authenticatable')->unconfirmed()->create();

        $this->actingAs($user);
        $this->deleteJson('/settings/profile')->assertStatus(423);
        $this->postJson(route('keyring.confirm.verify', 'password'), ['password' => 'password'])->assertOk();
        $this->deleteJson('/settings/profile')->assertOk()->assertJson(['redirect' => url('/')]);

        $this->assertGuest();
        $this->assertModelMissing($user);
        $this->assertDatabaseEmpty('keyring_authenticators');
    }

    public function test_users_without_a_password_can_delete_their_account(): void
    {
        $user = User::factory()->create(['password' => null]);
        $passkey = Authenticator::factory()->passkey()->established()->for($user, 'authenticatable')->create();

        $this->actingAs($user);
        $this->deleteJson('/settings/profile')->assertStatus(423);
        $this->getJson(route('keyring.confirm.challenge'))->assertOk()->assertJson(['props' => ['factor' => 'passkey']]);
        $this->assertModelExists($user);

        $this->verifiedWith($passkey);
        $this->delete('/settings/profile')->assertRedirect('/');

        $this->assertGuest();
        $this->assertModelMissing($user);
    }
}
