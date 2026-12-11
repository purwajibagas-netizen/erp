<?php

namespace Tests\\Feature;

use Tests\\TestCase;

class ApiStatusTest extends TestCase
{
    public function test_api_status_returns_versioned_success_envelope(): void
    {
        $response = $this->getJson('/api/v1/status');

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.version', '1')
            ->assertJsonStructure([
                'success',
                'data' => ['application', 'status', 'version'],
                'meta' => ['timestamp'],
            ]);
    }

    public function test_api_responses_include_a_request_correlation_id(): void
    {
        $response = $this->getJson('/api/v1/status');

        $response->assertOk();
        $this->assertNotEmpty($response->headers->get('X-Request-ID'));
    }
}
