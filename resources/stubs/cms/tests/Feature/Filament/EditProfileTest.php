<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use {{namespace}}Filament\Pages\Auth\EditProfile;
use {{namespace}}Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Keyring\Testing\InteractsWithKeyring;
use Livewire\Livewire;
use Tests\TestCase;

class EditProfileTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.env' => 'local']);
        $this->user = User::factory()->create(['name' => 'Before', 'email' => 'me@example.com']);
        $this->actingAs($this->user);
        Filament::setCurrentPanel('admin');
    }

    public function test_the_profile_links_to_the_shared_settings_outside_spa_navigation(): void
    {
        $page = $this->get('/admin/profile')->assertOk()->assertSee('me@example.com');

        foreach (['settings.profile.edit', 'settings.security.edit'] as $route) {
            $this->assertMatchesRegularExpression(
                '/<a(?![^>]*wire:navigate)[^>]*href="'.preg_quote(route($route), '/').'"(?![^>]*wire:navigate)/',
                (string) $page->getContent(),
            );
        }
    }

    public function test_the_name_can_be_changed(): void
    {
        Livewire::test(EditProfile::class)
            ->assertFormFieldExists('name')
            ->assertFormFieldDoesNotExist('email')
            ->assertFormFieldDoesNotExist('password')
            ->fillForm(['name' => 'After'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('After', $this->user->refresh()->name);
        $this->assertSame('me@example.com', $this->user->email);
    }
}
