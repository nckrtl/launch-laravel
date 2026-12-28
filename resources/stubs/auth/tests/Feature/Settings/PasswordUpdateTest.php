<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    private const string PASSWORD = 'seven purple kettles hum';

    public function test_the_password_page_is_part_of_security(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/password')
            ->assertRedirect('/settings/security');
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->freshAt(now());
        $this->putJson('/user/password', $this->form())
            ->assertOk()
            ->assertJson(['status' => 'password-updated']);

        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->refresh()->password));
        $this->assertAuthenticated();
    }

    public function test_updating_the_password_has_to_be_confirmed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->putJson('/user/password', $this->form())->assertStatus(423);

        $this->assertTrue(Hash::check('password', (string) $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->freshAt(now());
        $this->putJson('/user/password', ['current_password' => 'wrong-password'] + $this->form())
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('password', (string) $user->refresh()->password));
    }

    /**
     * @return array<string, string>
     */
    private function form(): array
    {
        return [
            'current_password' => 'password',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];
    }
}
