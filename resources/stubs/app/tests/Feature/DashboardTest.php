<?php

declare(strict_types=1);

namespace Tests\Feature;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('navigation.app.main.items.0.href', '/dashboard')
                ->where('navigation.app.main.items.0.external', false));
    }

    public function test_the_dashboard_is_home(): void
    {
        $this->assertSame('/dashboard', config('keyring.home'));
    }
}
