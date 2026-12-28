<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use {{namespace}}Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Keyring\Testing\InteractsWithKeyring;
use Tests\TestCase;

class ContentSecurityPolicyPagesTest extends TestCase
{
    use InteractsWithKeyring, RefreshDatabase;

    public function test_pages_never_allow_unsafe_eval(): void
    {
        config(['csp.enabled' => true, 'inertia.ssr.enabled' => false]);
        $this->withoutVite();

        foreach (['/login', '/register', '/forgot-password'] as $url) {
            $this->assertPolicy($url);
        }

        $this->actingAs(User::factory()->create());

        foreach (['/confirm', '/settings/profile', '/settings/security', '/settings/appearance'] as $url) {
            $this->assertPolicy($url);
        }

        if (Route::has('dashboard')) {
            $this->assertPolicy('/dashboard');
        }
    }

    private function assertPolicy(string $url): void
    {
        $policy = (string) $this->get($url)->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('script-src', $policy, $url);
        $this->assertStringNotContainsString('unsafe-eval', $policy, $url);
    }
}
