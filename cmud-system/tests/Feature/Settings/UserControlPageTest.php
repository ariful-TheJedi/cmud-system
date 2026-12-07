<?php

namespace Tests\Feature\Settings;

use App\Models\Security\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserControlPageTest extends TestCase
{
    public function test_guest_is_redirected_to_login_from_user_control(): void
    {
        $this->get('/settings/user-control')
            ->assertRedirect(route('login'));
    }

    public function test_regular_users_cannot_render_user_control_page(): void
    {
        $this->actingAs(new User(['name' => 'Test User', 'is_active' => true, 'is_super_admin' => false]))
            ->get('/settings/user-control')
            ->assertForbidden();
    }

    public function test_active_super_admin_can_render_the_user_control_page(): void
    {
        $this->actingAs(new User(['name' => 'Administrator', 'is_active' => true, 'is_super_admin' => true]))
            ->get('/settings/user-control')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/user-control/index'));
    }

    public function test_inactive_super_admin_cannot_render_user_control_page(): void
    {
        $this->actingAs(new User(['name' => 'Inactive Administrator', 'is_active' => false, 'is_super_admin' => true]))
            ->get('/settings/user-control')
            ->assertForbidden();
    }
}
