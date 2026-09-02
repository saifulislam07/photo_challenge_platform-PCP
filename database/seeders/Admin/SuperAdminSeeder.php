<?php

declare(strict_types=1);

namespace Database\Seeders\Admin;

use App\Enums\Admin\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The one account that can reach everything, so a fresh install has a way in.
 *
 * Credentials come from config (and so from the environment) rather than being
 * hard-coded, and the account is matched on e-mail -- so re-running this on an
 * existing database re-grants the role without minting a second super admin or
 * overwriting a password someone has already changed.
 *
 * Runs after RolePermissionSeeder, which is where the role itself is defined.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('admin-kit.super_admin.email');

        $user = User::query()->firstWhere('email', $email);

        if ($user === null) {
            $user = User::query()->create([
                'name' => (string) config('admin-kit.super_admin.name'),
                'email' => $email,
                'password' => (string) config('admin-kit.super_admin.password'),
                'status' => UserStatus::Active,
            ]);

            // Seeded by hand, so there is no inbox to confirm -- and an
            // unverified super admin would be locked out of the very screens
            // needed to fix that.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $user->assignRole((string) config('admin-kit.roles.protected_role'));
    }
}
