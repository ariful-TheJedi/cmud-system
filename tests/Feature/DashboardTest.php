<?php

namespace Tests\Feature;

use App\Models\Security\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs(new User([
            'name' => 'Test User',
            'is_active' => true,
            'is_super_admin' => true,
        ]));

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }
}
