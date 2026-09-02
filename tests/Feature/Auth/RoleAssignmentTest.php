<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\Admin\RolePermissionSeeder;
use Database\Seeders\Admin\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 1's role model: every registered member carries `user`, staff carry
 * something else, and the two are distinguishable without a separate flag.
 */
class RoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_registering_assigns_the_member_role()
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'member@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::where('email', 'member@example.com')->firstOrFail();

        $this->assertTrue($user->hasRole((string) config('admin-kit.roles.member_role')));
    }

    /**
     * Registration has to work against a database nobody has seeded -- every
     * fresh clone and every migrate:fresh starts there.
     */
    public function test_registering_works_before_the_roles_have_been_seeded()
    {
        $this->assertSame(0, Role::query()->count());

        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'member@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'member@example.com']);
    }

    public function test_the_member_role_grants_no_admin_access()
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();
        $user->assignRole((string) config('admin-kit.roles.member_role'));

        $this->actingAs($user, (string) config('admin-kit.guard'))
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }

    /**
     * scopeAdmins() decides who receives internal alerts (backup failures, new
     * contact messages). Before Phase 1 it meant "has any role", which the
     * member role would have turned into "every member on the platform".
     */
    public function test_members_are_not_counted_as_admins_for_alerts()
    {
        $this->seed(RolePermissionSeeder::class);

        $member = User::factory()->create();
        $member->assignRole((string) config('admin-kit.roles.member_role'));

        $judge = User::factory()->create();
        $judge->assignRole(RolePermissionSeeder::ROLE_JUDGE);

        $staff = User::factory()->create();
        $staff->assignRole(RolePermissionSeeder::ROLE_ADMIN);

        $this->assertEqualsCanonicalizing(
            [$judge->id, $staff->id],
            User::admins()->pluck('id')->all(),
        );
    }

    /**
     * A default password here would be shipped to production by the first
     * deployment that forgets to set the variable, on the one account that can
     * do everything. GitGuardian flagged exactly that after Phase 1; this is
     * what keeps it from coming back.
     */
    public function test_the_super_admin_password_has_no_default()
    {
        $key = 'SUPER_ADMIN_PASSWORD';
        $original = $_SERVER[$key] ?? $_ENV[$key] ?? null;

        unset($_SERVER[$key], $_ENV[$key]);
        putenv($key);

        try {
            // Re-evaluated with the variable genuinely absent, which is the
            // only state that shows whether the config file supplies a
            // fallback of its own. Reading config() would just return whatever
            // this machine's .env happens to hold.
            $config = require base_path('config/admin-kit.php');

            $this->assertNull($config['super_admin']['password']);
        } finally {
            if ($original !== null) {
                $_SERVER[$key] = $_ENV[$key] = $original;
                putenv("{$key}={$original}");
            }
        }
    }

    public function test_seeding_a_super_admin_without_a_password_fails_loudly()
    {
        config(['admin-kit.super_admin.password' => null]);

        $this->seed(RolePermissionSeeder::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SUPER_ADMIN_PASSWORD is not set');

        (new SuperAdminSeeder)->run();
    }

    /**
     * The variable is only consulted when the account has to be created, so an
     * environment that already has one can re-seed without it.
     */
    public function test_re_seeding_an_existing_super_admin_does_not_need_the_password()
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SuperAdminSeeder::class);

        config(['admin-kit.super_admin.password' => null]);

        (new SuperAdminSeeder)->run();

        $this->assertSame(1, User::where('email', config('admin-kit.super_admin.email'))->count());
    }

    public function test_the_super_admin_seeder_provisions_one_account_with_the_protected_role()
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SuperAdminSeeder::class);

        $email = (string) config('admin-kit.super_admin.email');
        $user = User::where('email', $email)->firstOrFail();

        $this->assertTrue($user->hasRole((string) config('admin-kit.roles.protected_role')));
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_re_seeding_does_not_create_a_second_super_admin_or_reset_the_password()
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(SuperAdminSeeder::class);

        $email = (string) config('admin-kit.super_admin.email');
        $original = User::where('email', $email)->firstOrFail();
        $original->update(['password' => 'changed-by-a-human']);
        $hashAfterChange = $original->fresh()->password;

        $this->seed(SuperAdminSeeder::class);

        $this->assertSame(1, User::where('email', $email)->count());
        $this->assertSame($hashAfterChange, User::where('email', $email)->firstOrFail()->password);
    }
}
