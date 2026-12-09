<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploymentAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_html_is_not_cached(): void
    {
        $response = $this->get(route('login'))->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_stale_inertia_version_requires_a_full_navigation_without_caching(): void
    {
        $response = $this->withHeaders([
            'X-Inertia' => 'true', 'X-Inertia-Version' => 'previous-release',
        ])->get(route('login'))->assertStatus(409)->assertHeader('X-Inertia-Location', route('login'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }
}
