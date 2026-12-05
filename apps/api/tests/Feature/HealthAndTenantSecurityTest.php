<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthAndTenantSecurityTest extends TestCase
{
    public function test_application_health_endpoint_is_available(): void
    {
        $this->getJson('/up')->assertOk();
    }

    public function test_store_api_requires_tenant_context(): void
    {
        $this->getJson('/api/store/products')
            ->assertStatus(400)
            ->assertJsonStructure(['message']);
    }

    public function test_security_headers_are_applied(): void
    {
        $response = $this->getJson('/api/store/products', [
            'X-Nexora-Tenant' => 'missing-tenant',
        ]);
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Content-Security-Policy');
    }

    public function test_protected_cms_route_requires_session(): void
    {
        $this->getJson('/api/cms/entries')
            ->assertStatus(401)
            ->assertJsonStructure(['message']);
    }
}
