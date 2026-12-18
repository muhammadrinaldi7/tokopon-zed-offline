<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiClientKeyAndCorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_endpoints_succeed_when_client_key_requirement_is_disabled(): void
    {
        config(['api_security.require_client_key' => false]);

        $endpoints = [
            '/api/v1/catalog/warehouses',
            '/api/v1/mobile/warehouses',
            '/api/v1/public/trade-in/brands',
            '/api/v1/public/chat/status',
        ];

        foreach ($endpoints as $endpoint) {
            $this->getJson($endpoint)->assertStatus(200);
        }
    }

    public function test_public_and_catalog_endpoints_enforce_client_key_when_enabled(): void
    {
        config([
            'api_security.require_client_key' => true,
            'api_security.client_keys' => ['web-key-123', 'mobile-key-456'],
            'api_security.header_name' => 'X-Client-Key',
        ]);

        $endpoints = [
            '/api/v1/catalog/warehouses',
            '/api/v1/mobile/warehouses',
            '/api/v1/public/trade-in/brands',
            '/api/v1/public/chat/status',
        ];

        foreach ($endpoints as $endpoint) {
            // 1. Tanpa header -> 403
            $this->flushHeaders()
                ->getJson($endpoint)
                ->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Akses API ditolak.',
                ]);

            // 2. Header salah -> 403
            $this->getJson($endpoint, ['X-Client-Key' => 'wrong-key'])
                ->assertStatus(403)
                ->assertJson([
                    'success' => false,
                    'message' => 'Akses API ditolak.',
                ]);

            // 3. Key web proxy valid -> 200
            $this->getJson($endpoint, ['X-Client-Key' => 'web-key-123'])
                ->assertStatus(200);

            // 4. Key mobile app valid -> 200
            $this->getJson($endpoint, ['X-Client-Key' => 'mobile-key-456'])
                ->assertStatus(200);
        }
    }

    public function test_webhooks_are_not_blocked_by_client_key_middleware(): void
    {
        config([
            'api_security.require_client_key' => true,
            'api_security.client_keys' => ['web-key-123'],
            'api_security.header_name' => 'X-Client-Key',
        ]);

        $resp = $this->postJson('/api/webhooks/accurate', []);

        $this->assertNotSame('Akses API ditolak.', $resp->json('message'));
    }

    public function test_cors_config_defaults_to_wildcard_when_env_not_set(): void
    {
        $this->assertSame(['*'], config('cors.allowed_origins'));
    }
}
