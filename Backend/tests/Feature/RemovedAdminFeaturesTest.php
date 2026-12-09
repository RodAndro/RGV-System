<?php

namespace Tests\Feature;

use Tests\TestCase;

class RemovedAdminFeaturesTest extends TestCase
{
    public function test_removed_settings_health_and_ai_routes_return_not_found(): void
    {
        $this->post('/admin/settings')->assertNotFound();

        foreach ([
            '/admin/settings',
            '/admin/system-health',
            '/admin/ai/insights',
            '/admin/ai/forecast',
            '/admin/ai/inventory-recommendations',
            '/api/v1/ai/insights',
            '/api/v1/ai/forecast',
            '/api/v1/ai/inventory-recommendations',
        ] as $path) {
            $this->get($path)->assertNotFound();
        }
    }
}
