<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Horizon's dashboard shows every queued job's payload, so the only thing
 * standing in front of it outside local development is the `viewHorizon`
 * gate defined in HorizonServiceProvider. These tests pin that gate down --
 * a stray `return true` there would otherwise publish the queue to the
 * whole internet without failing a single other test.
 */
class HorizonAccessTest extends TestCase
{
    use RefreshDatabase;

    private function horizonUrl(): string
    {
        return '/'.ltrim((string) config('horizon.path', 'horizon'), '/');
    }

    public function test_guests_cannot_reach_the_horizon_dashboard()
    {
        $this->get($this->horizonUrl())->assertForbidden();
    }

    public function test_an_authenticated_user_without_the_permission_cannot_reach_it()
    {
        Permission::findOrCreate('horizon.view', config('admin-kit.permission_guard'));

        $this->actingAs(User::factory()->create())
            ->get($this->horizonUrl())
            ->assertForbidden();
    }

    public function test_a_user_granted_horizon_view_can_reach_it()
    {
        Permission::findOrCreate('horizon.view', config('admin-kit.permission_guard'));

        $user = User::factory()->create();
        $user->givePermissionTo('horizon.view');

        $this->actingAs($user)
            ->get($this->horizonUrl())
            ->assertOk();
    }

    /**
     * Horizon ships an `|| app()->environment('local')` escape hatch that would
     * open the dashboard to anyone on a box whose APP_ENV happens to be
     * "local" -- a shared staging server, say. HorizonServiceProvider drops
     * it; this is what keeps it dropped.
     */
    public function test_the_local_environment_does_not_bypass_the_gate()
    {
        $this->app->detectEnvironment(fn (): string => 'local');

        $this->assertSame('local', $this->app->environment());

        $this->get($this->horizonUrl())->assertForbidden();
    }

    public function test_the_protected_role_reaches_it_without_being_granted_the_permission()
    {
        $user = User::factory()->create();
        $user->assignRole(
            Role::findOrCreate((string) config('admin-kit.roles.protected_role'), (string) config('admin-kit.permission_guard')),
        );

        $this->actingAs($user)
            ->get($this->horizonUrl())
            ->assertOk();
    }
}
