<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Keyring\Events\ProtectionBypassed;
use Keyring\Models\Authenticator;
use Keyring\Sessions\Sessions;
use Keyring\Testing\InteractsWithKeyring;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    private const string PASSWORD = 'seven purple kettles hum';

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'local']);
        Notification::fake();
        $this->admin = User::factory()->create();
        $this->user = User::factory()->create(['email' => 'before@example.com']);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    public function test_admins_can_create_users(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Grace', 'email' => ' New@Example.com', 'password' => self::PASSWORD])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'new@example.com')->sole();
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $created->password));
        Notification::assertSentToTimes($created, VerifyEmail::class, 1);
    }

    public function test_new_users_need_a_free_address_and_a_long_password(): void
    {
        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Grace', 'email' => 'Before@Example.com', 'password' => 'fourteen-chars'])
            ->call('create')
            ->assertHasFormErrors(['email', 'password']);

        $this->assertSame(2, User::query()->count());
    }

    public function test_editing_a_name_keeps_the_address_verified(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->user->id])
            ->assertFormFieldHidden('password')
            ->fillForm(['name' => 'After'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('After', $this->user->refresh()->name);
        $this->assertTrue($this->user->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_editing_an_email_address_asks_for_verification_again(): void
    {
        Event::fake([ProtectionBypassed::class]);

        Livewire::test(EditUser::class, ['record' => $this->user->id])
            ->fillForm(['email' => 'after@example.com'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('after@example.com', $this->user->refresh()->email);
        $this->assertFalse($this->user->hasVerifiedEmail());
        Notification::assertSentToTimes($this->user, VerifyEmail::class, 1);
        Notification::assertCount(1);
        Event::assertDispatched(fn (ProtectionBypassed $event): bool => filled($event->reason));
    }

    public function test_admins_change_their_own_address_in_their_settings(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->admin->id])
            ->assertFormFieldDisabled('email')
            ->assertActionHidden(DeleteAction::class);
    }

    public function test_admins_can_send_a_password_reset_link(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->user->id])
            ->callAction(TestAction::make('sendPasswordResetLink')->schemaComponent('password-actions'))
            ->assertNotified();

        Notification::assertSentTo($this->user, ResetPassword::class);
    }

    public function test_admins_can_delete_users(): void
    {
        Livewire::test(EditUser::class, ['record' => $this->user->id])->callAction(DeleteAction::class);

        $this->assertModelMissing($this->user);
    }

    public function test_resetting_a_factor_signs_the_user_out_and_removes_only_that_factor(): void
    {
        $app = Authenticator::factory()->totp()->established()->for($this->user, 'authenticatable')->create();
        $passkey = Authenticator::factory()->passkey()->established()->for($this->user, 'authenticatable')->create();
        $adminApp = Authenticator::factory()->totp()->established()->for($this->admin, 'authenticatable')->create();

        $this->post('/logout');
        $this->actingAs($this->user)->get('/settings/profile')->assertOk();
        $this->assertCount(1, app(Sessions::class)->active($this->user));
        $this->flushSession();
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)->callTableAction('resetTwoFactorAuthentication', $this->user);

        $this->assertCount(0, app(Sessions::class)->active($this->user));
        $this->assertModelMissing($app);
        $this->assertModelExists($passkey);
        $this->assertModelExists($adminApp);
    }

    public function test_passkeys_can_be_reset_while_editing_a_user(): void
    {
        $app = Authenticator::factory()->totp()->established()->for($this->user, 'authenticatable')->create();
        $passkey = Authenticator::factory()->passkey()->established()->for($this->user, 'authenticatable')->create();

        Livewire::test(EditUser::class, ['record' => $this->user->id])
            ->callAction(TestAction::make('resetPasskeys')->schemaComponent('security-actions'));

        $this->assertModelMissing($passkey);
        $this->assertModelExists($app);
    }

    public function test_admins_can_not_reset_their_own_factors(): void
    {
        $app = Authenticator::factory()->totp()->established()->for($this->admin, 'authenticatable')->create();

        Livewire::test(ListUsers::class)->assertTableActionHidden('resetTwoFactorAuthentication', $this->admin);

        try {
            UserResource::resetFactor($this->admin, 'totp');
            $this->fail('An admin reset their own factor.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertModelExists($app);
    }

    public function test_the_list_shows_factors_without_a_query_for_each_user(): void
    {
        Authenticator::factory()->totp()->established()->for($this->user, 'authenticatable')->create();
        $queries = fn (): int => collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_contains($query['query'], 'keyring_authenticators'))
            ->count();

        DB::enableQueryLog();
        Livewire::test(ListUsers::class)
            ->assertTableColumnStateSet('has_totp', true, $this->user)
            ->assertTableColumnStateSet('has_totp', false, $this->admin);
        $few = $queries();

        User::factory()->count(5)->create();
        DB::flushQueryLog();
        Livewire::test(ListUsers::class)->assertCountTableRecords(7);

        $this->assertLessThanOrEqual($few, $queries());
    }
}
