<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Keyring\Models\Authenticator;
use Keyring\Testing\InteractsWithKeyring;
use Keyring\Testing\VirtualAuthenticator;
use Tests\TestCase;

class SecuritySettingsTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_security_page_is_displayed(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/security')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('authenticators', [])
                ->where('hasPassword', true)
                ->where('asksCurrentPassword', true)
                ->where('asksPasswordToAdd', true)
                ->where('minimumPasswordLength', 15));
    }

    public function test_the_page_never_shows_secrets_or_recovery_codes(): void
    {
        $user = User::factory()->create();
        Authenticator::factory()->totp('JBSWY3DPEHPK3PXP')->established()->for($user, 'authenticatable')->create();
        Authenticator::factory()->recoveryCodes(['aaaa-bbbb-cccc-dddd-eeee-ffff-gg'])->established()->for($user, 'authenticatable')->create();

        $this->actingAs($user)
            ->get('/settings/security')
            ->assertInertia(fn (Assert $page) => $page
                ->has('authenticators', 2)
                ->where('asksPasswordToAdd', false)
                ->where('minimumPasswordLength', 8))
            ->assertDontSee('JBSWY3DPEHPK3PXP')
            ->assertDontSee('aaaa-bbbb');
    }

    public function test_changing_sign_in_methods_has_to_be_confirmed(): void
    {
        $user = User::factory()->create();
        $app = Authenticator::factory()->totp()->established()->for($user, 'authenticatable')->create();
        $this->actingAs($user);

        $this->postJson(route('keyring.authenticators.store', 'passkey'))->assertStatus(423);
        $this->postJson(route('keyring.authenticators.store', 'recovery'))->assertStatus(423);
        $this->patchJson(route('keyring.authenticators.update', $app->id), ['name' => 'Other'])->assertStatus(423);
        $this->deleteJson(route('keyring.authenticators.destroy', $app->id))->assertStatus(423);

        $this->assertModelExists($app);
    }

    public function test_users_with_only_a_password_can_add_an_authenticator_app(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->freshAt(now());

        $this->postJson(route('keyring.authenticators.store', 'totp'))->assertJsonValidationErrors('password');

        $enrollment = $this->postJson(route('keyring.authenticators.store', 'totp'), ['name' => 'Phone', 'password' => 'password'])
            ->assertOk()
            ->json('enrollment');
        $this->assertDatabaseEmpty('keyring_authenticators');

        $added = $this->postJson(route('keyring.authenticators.confirm', 'totp'), ['code' => $this->totpCode($enrollment['secret'])])
            ->assertOk()
            ->assertJson(['status' => 'authenticator-added', 'authenticator' => ['name' => 'Phone']]);

        // The only time these codes are shown.
        $codes = $added->json('recoveryCodes');
        $this->assertCount(8, $codes);
        $this->get('/settings/security')
            ->assertInertia(fn (Assert $page) => $page->has('authenticators', 2))
            ->assertDontSee($codes[0]);
    }

    public function test_users_with_only_a_password_can_add_a_passkey(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->freshAt(now());

        $options = $this->postJson(route('keyring.authenticators.store', 'passkey'), ['password' => 'password'])
            ->assertOk()
            ->json('enrollment.options');
        $this->postJson(route('keyring.authenticators.confirm', 'passkey'), [
            'name' => 'Laptop',
            'credential' => (new VirtualAuthenticator)->register($options),
        ])->assertOk()->assertJson(['authenticator' => ['factor' => 'passkey', 'name' => 'Laptop']]);
    }

    public function test_authenticators_can_be_renamed_and_removed(): void
    {
        $user = User::factory()->create();
        $app = Authenticator::factory()->totp()->established()->for($user, 'authenticatable')->create();
        $this->actingAs($user)->verifiedWith($app);

        $this->patchJson(route('keyring.authenticators.update', $app->id), ['name' => 'Work phone'])->assertOk();
        $this->assertSame('Work phone', $app->refresh()->name);

        // The password then protects the account by itself, so it's asked for and has to be long enough.
        $this->deleteJson(route('keyring.authenticators.destroy', $app->id))->assertJsonValidationErrors('password');
        $this->deleteJson(route('keyring.authenticators.destroy', $app->id), ['password' => 'password'])
            ->assertJsonValidationErrors('password');
        $this->assertModelExists($app);

        $user->newQuery()->whereKey($user->getKey())->update(['password' => bcrypt('seven purple kettles hum')]);
        $this->actingAs($user->fresh() ?? $user)->verifiedWith($app);
        $this->deleteJson(route('keyring.authenticators.destroy', $app->id), ['password' => 'seven purple kettles hum'])
            ->assertOk()
            ->assertJson(['status' => 'authenticator-removed']);
        $this->assertModelMissing($app);
    }

    public function test_recovery_codes_can_be_replaced(): void
    {
        $user = User::factory()->create();
        $app = Authenticator::factory()->totp()->established()->for($user, 'authenticatable')->create();
        $old = Authenticator::factory()->recoveryCodes()->established()->for($user, 'authenticatable')->create();
        $this->actingAs($user)->verifiedWith($app);

        $codes = $this->postJson(route('keyring.authenticators.store', 'recovery'))->assertOk()->json('enrollment.codes');
        $this->assertCount(8, $codes);
        $this->assertModelExists($old);

        $this->postJson(route('keyring.authenticators.confirm', 'recovery'))->assertOk();
        $this->assertModelMissing($old);
        $this->assertSame(1, $user->authenticators()->where('factor', 'recovery')->count());
    }
}
