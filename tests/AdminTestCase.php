<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Base class for admin-panel feature tests.
 *
 * The panel runs on its own session guard (config('admin-kit.guard')), applied
 * to real requests by SetAdminGuard. Tests never pass through that middleware
 * when they call actingAs(), so without this override every admin test would
 * authenticate on the public 'web' guard and then be bounced to the login
 * screen -- the guard split would look broken when it is in fact working.
 *
 * Overriding here rather than at each of the ~200 call sites also means a
 * later change of guard name is a one-line change.
 */
abstract class AdminTestCase extends TestCase
{
    /**
     * @param  string|null  $guard
     */
    public function actingAs(Authenticatable $user, $guard = null): static
    {
        return parent::actingAs($user, $guard ?? $this->adminGuard());
    }

    /**
     * @param  string|null  $guard
     */
    public function assertAuthenticated($guard = null): static
    {
        return parent::assertAuthenticated($guard ?? $this->adminGuard());
    }

    /**
     * @param  string|null  $guard
     */
    public function assertGuest($guard = null): static
    {
        return parent::assertGuest($guard ?? $this->adminGuard());
    }

    /**
     * @param  Authenticatable  $user
     * @param  string|null  $guard
     */
    public function assertAuthenticatedAs($user, $guard = null): static
    {
        return parent::assertAuthenticatedAs($user, $guard ?? $this->adminGuard());
    }

    private function adminGuard(): string
    {
        return (string) config('admin-kit.guard');
    }
}
