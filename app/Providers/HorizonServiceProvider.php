<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Configure the Horizon authorization services.
     *
     * Overridden to drop the `|| app()->environment('local')` escape hatch the
     * parent ships with. That default makes the dashboard -- and every queued
     * job payload visible on it -- world-readable on any box where APP_ENV
     * happens to be "local", which on a shared staging server is a data leak
     * rather than a convenience. Here the gate below is the only way in, in
     * every environment, so what the tests assert is what production does.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn ($request): bool => Gate::check('viewHorizon', [$request->user()]));
    }

    /**
     * Register the Horizon gate.
     *
     * Horizon's dashboard exposes every queued job's payload -- e-mail
     * addresses, notification bodies, upload paths -- so it is gated on an
     * explicit permission rather than a hard-coded e-mail allow-list.
     * `horizon.view` is seeded by RolePermissionSeeder, and the protected role
     * (config('admin-kit.roles.protected_role')) passes it for free via the
     * Gate::before() hook in AppServiceProvider.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user): bool => $user?->can('horizon.view') ?? false);
    }
}
