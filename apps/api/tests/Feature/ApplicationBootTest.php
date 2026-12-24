<?php

namespace Tests\Feature;

use Tests\TestCase;

final class ApplicationBootTest extends TestCase
{
    public function test_service_root_returns_machine_readable_status(): void
    {
        $this->getJson('/')
            ->assertOk()
            ->assertExactJson([
                'service' => 'mini-crm-ai-ops',
                'status' => 'ok',
            ]);
    }

    public function test_framework_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }
}
