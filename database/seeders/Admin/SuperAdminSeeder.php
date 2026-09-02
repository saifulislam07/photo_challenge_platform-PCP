<?php

declare(strict_types=1);

namespace Database\Seeders\Admin;

use App\Enums\Admin\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * The one account that can reach everything, so a fresh install has a way in.
 *
 * Credentials come from config (and so from the environment); the password has
 * no default and the seeder fails loudly without one -- see password(). The
 * account is matched on e-mail, so re-running this on an existing database
 * re-grants the role without minting a second super admin or overwriting a
 * password someone has already changed.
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
                'password' => $this->password(),
                'status' => UserStatus::Active,
            ]);

            // Seeded by hand, so there is no inbox to confirm -- and an
            // unverified super admin would be locked out of the very screens
            // needed to fix that.
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $user->assignRole((string) config('admin-kit.roles.protected_role'));
    }

    /**
     * The password for a newly provisioned super admin.
     *
     * Refuses to invent one. A default here -- even a "temporary" one -- is
     * shipped straight to production by the first deployment that forgets to
     * set the variable, and the account it protects can do everything. Failing
     * the seed is recoverable in ten seconds; a guessable super admin is not.
     *
     * Only reached when the account does not already exist, so re-seeding an
     * environment that has one never needs the variable at all.
     *
     * @throws RuntimeException
     */
    private function password(): string
    {
        $password = (string) config('admin-kit.super_admin.password', '');

        if (trim($password) === '') {
            throw new RuntimeException(
                'SUPER_ADMIN_PASSWORD is not set. Set it in .env to the password you want the '
                .'seeded super admin to have, then run this seeder again.',
            );
        }

        return $password;
    }
}
