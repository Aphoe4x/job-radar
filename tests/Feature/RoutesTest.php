<?php

namespace Tests\Feature;

use Tests\TestCase;

class RoutesTest extends TestCase
{
    public function test_root_redirects_to_the_shortlist(): void
    {
        $this->get('/')->assertRedirect('/jobs');
    }

    public function test_shortlist_page_renders(): void
    {
        $response = $this->get('/jobs');

        $response->assertOk();
        $response->assertSee('Ranked roles');
        $response->assertSee('Search roles');
    }

    public function test_health_endpoint_reports_ok(): void
    {
        $this->get('/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }
}
