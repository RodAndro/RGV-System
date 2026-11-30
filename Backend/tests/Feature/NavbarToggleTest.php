<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\WithRoles;
use Tests\TestCase;

class NavbarToggleTest extends TestCase
{
    use RefreshDatabase;
    use WithRoles;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->ensureRoles();
    }

    public function test_admin_pages_include_navbar_hide_and_show_controls(): void
    {
        $admin = $this->createAdmin();

        foreach (['admin.dashboard', 'admin.inventories.index', 'profile.edit'] as $route) {
            $response = $this->actingAs($admin)->get(route($route));

            $response->assertOk()
                ->assertSee('rgvDashboardShell()', false)
                ->assertSee('data-navbar-toggle', false)
                ->assertSee('data-navbar-hide', false)
                ->assertSee('app-sidebar', false)
                ->assertSee('app-sidebar-spacer', false)
                ->assertSee('navbar-hidden', false);
        }
    }

    public function test_employee_pages_include_navbar_hide_and_show_controls(): void
    {
        $employee = $this->createEmployee();

        foreach (['employee.dashboard', 'employee.inventories.index', 'employee.borrow-requests.index', 'profile.edit'] as $route) {
            $response = $this->actingAs($employee)->get(route($route));

            $response->assertOk()
                ->assertSee('rgvDashboardShell()', false)
                ->assertSee('data-navbar-toggle', false)
                ->assertSee('data-navbar-hide', false)
                ->assertSee('app-sidebar', false)
                ->assertSee('app-sidebar-spacer', false)
                ->assertSee('navbar-hidden', false);
        }
    }
}
