<?php

namespace Tests\Feature\Admin;

use App\Models\Admin\Menu;
use Database\Seeders\Admin\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\AdminTestCase;

class RolePermissionSeederTest extends AdminTestCase
{
    use RefreshDatabase;

    private function runRoleSeeder(): void
    {
        (new RolePermissionSeeder)->run();
    }

    public function test_it_creates_the_base_permission_set()
    {
        $this->runRoleSeeder();

        $this->assertSame(
            [
                'activity-log.view', 'ads.manage', 'awards.manage', 'backups.manage', 'comments.moderate',
                'contact-messages.delete', 'contact-messages.manage', 'contact-messages.view',
                'dashboard.view', 'exhibitions.manage', 'exhibitions.select', 'horizon.view',
                'judging.score', 'leaderboard.manage', 'media.manage', 'menus.manage', 'pages.create', 'pages.delete', 'pages.update',
                'pages.view', 'permissions.manage', 'roles.manage', 'settings.integrations.manage', 'settings.manage',
                'sponsors.manage',
                'upload-calendars.manage', 'users.create', 'users.delete', 'users.update', 'users.view',
            ],
            Permission::query()->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_it_creates_the_platform_roles()
    {
        $this->runRoleSeeder();

        // Slugs, not display strings: one identifier that survives a URL, a
        // JSON payload and the Flutter client unchanged. Views render them
        // through role_label().
        $this->assertSame(
            ['admin', 'editor', 'judge', 'super-admin', 'user'],
            Role::query()->orderBy('name')->pluck('name')->all(),
        );
    }

    public function test_the_member_role_carries_no_permissions()
    {
        $this->runRoleSeeder();

        $member = Role::query()->where('name', config('admin-kit.roles.member_role'))->firstOrFail();

        $this->assertCount(0, $member->permissions);
    }

    public function test_the_protected_role_has_every_permission()
    {
        $this->runRoleSeeder();

        $superAdmin = Role::query()->where('name', config('admin-kit.roles.protected_role'))->firstOrFail();

        $this->assertSame(
            Permission::query()->orderBy('name')->pluck('name')->all(),
            $superAdmin->permissions->pluck('name')->sort()->values()->all(),
        );
    }

    public function test_admin_and_editor_get_a_narrower_permission_set()
    {
        $this->runRoleSeeder();

        $admin = Role::query()->where('name', 'admin')->firstOrFail();
        $editor = Role::query()->where('name', 'editor')->firstOrFail();

        $this->assertEqualsCanonicalizing(
            [
                'dashboard.view', 'users.view', 'users.create', 'users.update', 'users.delete',
                'settings.integrations.manage', 'settings.manage', 'pages.view', 'pages.create', 'pages.update',
                'pages.delete', 'media.manage', 'contact-messages.view', 'contact-messages.manage', 'contact-messages.delete',
                'activity-log.view', 'backups.manage', 'horizon.view', 'upload-calendars.manage',
                'leaderboard.manage', 'exhibitions.manage', 'exhibitions.select', 'judging.score',
                'awards.manage', 'comments.moderate',
                // sponsors.manage but deliberately not ads.manage: ad_code is
                // raw markup injected into every public page, so it stays with
                // super-admin rather than travelling with the admin role.
                'sponsors.manage',
            ],
            $admin->permissions->pluck('name')->all(),
        );

        $this->assertEqualsCanonicalizing(
            [
                'dashboard.view', 'users.view', 'pages.view', 'pages.create', 'pages.update', 'media.manage',
                'contact-messages.view', 'contact-messages.manage', 'comments.moderate',
            ],
            $editor->permissions->pluck('name')->all(),
        );

        // Editor can see users but not delete them, and can write pages but not delete them.
        $this->assertFalse($editor->hasPermissionTo('users.delete'));
        $this->assertFalse($editor->hasPermissionTo('pages.delete'));
        $this->assertFalse($editor->hasPermissionTo('contact-messages.delete'));
        $this->assertFalse($editor->hasPermissionTo('activity-log.view'));
        $this->assertFalse($editor->hasPermissionTo('backups.manage'));
        $this->assertFalse($editor->hasPermissionTo('horizon.view'));
        $this->assertFalse($editor->hasPermissionTo('upload-calendars.manage'));
        $this->assertFalse($editor->hasPermissionTo('leaderboard.manage'));
        $this->assertFalse($editor->hasPermissionTo('exhibitions.manage'));
        $this->assertFalse($editor->hasPermissionTo('exhibitions.select'));
        $this->assertFalse($editor->hasPermissionTo('judging.score'));
        $this->assertFalse($editor->hasPermissionTo('awards.manage'));
    }

    public function test_it_seeds_the_menus_table_matching_the_config_driven_menu()
    {
        $this->runRoleSeeder();

        $this->assertSame(19, Menu::query()->count());

        $settings = Menu::query()->where('label', 'Settings')->firstOrFail();
        $this->assertNull($settings->parent_id);

        $children = Menu::query()->where('parent_id', $settings->id)->orderBy('order')->pluck('label')->all();
        $this->assertSame(['General', 'Integrations', 'Menus', 'Roles', 'Permissions', 'Activity Log', 'Queue Monitor'], $children);
    }

    public function test_re_seeding_does_not_duplicate_permissions_roles_or_menus()
    {
        $this->runRoleSeeder();
        $this->runRoleSeeder();

        $this->assertSame(30, Permission::query()->count());
        $this->assertSame(5, Role::query()->count());
        $this->assertSame(19, Menu::query()->count());
    }
}
