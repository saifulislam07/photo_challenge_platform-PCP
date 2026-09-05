<?php

declare(strict_types=1);

namespace Database\Seeders\Admin;

use App\Models\Admin\Menu;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Base permissions + the platform's five roles, plus a matching seed of the
 * `menus` table so switching ADMIN_MENU_DRIVER to "database" later costs
 * nothing but flipping the env var -- see DatabaseMenuSource.
 *
 * Role names are lower-case slugs (super-admin, admin, editor, judge, user)
 * rather than display strings, so the same identifier survives a trip through
 * a URL, a JSON payload and the Flutter client unchanged. Views render them
 * through Str::headline() when a human has to read one.
 */
class RolePermissionSeeder extends Seeder
{
    public const ROLE_ADMIN = 'admin';

    public const ROLE_EDITOR = 'editor';

    public const ROLE_JUDGE = 'judge';

    public const ROLE_MEMBER = 'user';

    /**
     * @var list<string>
     */
    private const PERMISSIONS = [
        'dashboard.view',
        'users.view',
        'users.create',
        'users.update',
        'users.delete',
        'menus.manage',
        'roles.manage',
        'permissions.manage',
        'settings.integrations.manage',
        'settings.manage',
        'pages.view',
        'pages.create',
        'pages.update',
        'pages.delete',
        'media.manage',
        'contact-messages.view',
        'contact-messages.manage',
        'contact-messages.delete',
        'activity-log.view',
        'backups.manage',
        'horizon.view',
        'upload-calendars.manage',
        'leaderboard.manage',
        'exhibitions.manage',
        'exhibitions.select',
        'judging.score',
        'awards.manage',
        'comments.moderate',
        'sponsors.manage',
        'ads.manage',
    ];

    public function run(): void
    {
        $guard = (string) config('admin-kit.permission_guard');

        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, $guard);
        }

        // Always kept in sync with every permission that exists -- see
        // AppServiceProvider's Gate::before() hook and RoleController's own
        // enforcement of the same rule when this role is edited later.
        Role::findOrCreate((string) config('admin-kit.roles.protected_role'), $guard)
            ->syncPermissions(Permission::query()->where('guard_name', $guard)->get());

        Role::findOrCreate(self::ROLE_ADMIN, $guard)->syncPermissions([
            'dashboard.view',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'settings.integrations.manage',
            'settings.manage',
            'pages.view',
            'pages.create',
            'pages.update',
            'pages.delete',
            'media.manage',
            'contact-messages.view',
            'contact-messages.manage',
            'contact-messages.delete',
            'activity-log.view',
            'backups.manage',
            'horizon.view',
            'upload-calendars.manage',
            'leaderboard.manage',
            'exhibitions.manage',
            'exhibitions.select',
            'judging.score',
            'awards.manage',
            'comments.moderate',
            'sponsors.manage',
            // Deliberately narrower than sponsors.manage: ad_code is raw
            // markup injected into every public page, so it stays with
            // super-admin rather than travelling with the admin role.
        ]);

        // Editor manages content (can write and publish pages, and needs
        // the library to put images in that content) but not delete pages,
        // and stays read-only on Users -- same shape as before, just with
        // the CMS and Media Library added. Can read and reply to contact
        // messages (a content-adjacent task) but not delete them.
        Role::findOrCreate(self::ROLE_EDITOR, $guard)->syncPermissions([
            'dashboard.view',
            'users.view',
            'pages.view',
            'pages.create',
            'pages.update',
            'media.manage',
            'contact-messages.view',
            'contact-messages.manage',
            'comments.moderate',
        ]);

        // Judges score exhibition submissions (Phase 6) and need to reach the
        // panel to do it, but nothing else in it. The judging permissions
        // themselves arrive with the feature; the role exists from Phase 1 so
        // an admin can hand it out before then.
        // A judge reaches the panel and nothing else. The menu is filtered by
        // the same permissions (config/admin-kit.php), so signing in as a judge
        // shows a sidebar with one item on it.
        //
        // Deliberately without 'exhibitions.select': marking work and deciding
        // what wins are different jobs, and a judge who could see the running
        // ranking would be judging against it.
        Role::findOrCreate(self::ROLE_JUDGE, $guard)->syncPermissions([
            'dashboard.view',
            'judging.score',
        ]);

        // Every registered member. Deliberately carries no permissions: it
        // marks someone as an ordinary participant, and its absence -- not its
        // presence -- is what User::scopeAdmins() keys on.
        Role::findOrCreate(self::ROLE_MEMBER, $guard)->syncPermissions([]);

        $this->seedMenus();
    }

    /**
     * Mirrors config('admin-kit.menu.items') -- see config/admin-kit.php --
     * one-to-one. Skipped on a re-seed so re-running this command doesn't
     * duplicate every row.
     */
    private function seedMenus(): void
    {
        if (Menu::query()->exists()) {
            return;
        }

        Menu::query()->create(['label' => 'Dashboard', 'icon' => 'dashboard', 'route' => 'admin.dashboard', 'order' => 0]);

        Menu::query()->create([
            'label' => 'Users', 'icon' => 'users', 'route' => 'admin.users.index',
            'order' => 1, 'permission_name' => 'users.view',
        ]);

        Menu::query()->create([
            'label' => 'Pages', 'icon' => 'file-text', 'route' => 'admin.pages.index',
            'order' => 2, 'permission_name' => 'pages.view',
        ]);

        Menu::query()->create([
            'label' => 'Media', 'icon' => 'image', 'route' => 'admin.media.index',
            'order' => 3, 'permission_name' => 'media.manage',
        ]);

        Menu::query()->create([
            'label' => 'Contact Messages', 'icon' => 'mail', 'route' => 'admin.contact-messages.index',
            'order' => 4, 'permission_name' => 'contact-messages.view',
        ]);

        Menu::query()->create([
            'label' => 'Challenge Periods', 'icon' => 'calendar', 'route' => 'admin.upload-calendars.index',
            'order' => 5, 'permission_name' => 'upload-calendars.manage',
        ]);

        Menu::query()->create([
            'label' => 'Exhibitions', 'icon' => 'layers', 'route' => 'admin.exhibitions.index',
            'order' => 6, 'permission_name' => 'exhibitions.manage',
        ]);

        Menu::query()->create([
            'label' => 'Judging', 'icon' => 'star', 'route' => 'admin.judging.index',
            'order' => 7, 'permission_name' => 'judging.score',
        ]);

        Menu::query()->create([
            'label' => 'Leaderboard', 'icon' => 'trophy', 'route' => 'admin.leaderboard.index',
            'order' => 8, 'permission_name' => 'leaderboard.manage',
        ]);

        Menu::query()->create([
            'label' => 'Awards', 'icon' => 'star', 'route' => 'admin.awards.index',
            'order' => 9, 'permission_name' => 'awards.manage',
        ]);

        Menu::query()->create([
            'label' => 'Backups', 'icon' => 'database', 'route' => 'admin.backups.index',
            'order' => 10, 'permission_name' => 'backups.manage',
        ]);

        $settings = Menu::query()->create(['label' => 'Settings', 'icon' => 'settings', 'order' => 11]);

        $children = [
            ['label' => 'General', 'route' => 'admin.settings.edit', 'permission_name' => 'settings.manage'],
            ['label' => 'Integrations', 'route' => 'admin.settings.integrations.edit', 'permission_name' => 'settings.integrations.manage'],
            ['label' => 'Menus', 'route' => 'admin.menus.index', 'permission_name' => 'menus.manage'],
            ['label' => 'Roles', 'route' => 'admin.roles.index', 'permission_name' => 'roles.manage'],
            ['label' => 'Permissions', 'route' => 'admin.permissions.index', 'permission_name' => 'permissions.manage'],
            ['label' => 'Activity Log', 'route' => 'admin.activity-log.index', 'permission_name' => 'activity-log.view'],
            ['label' => 'Queue Monitor', 'url' => '/'.ltrim((string) config('horizon.path', 'horizon'), '/'), 'permission_name' => 'horizon.view'],
        ];

        foreach ($children as $order => $child) {
            Menu::query()->create($child + ['parent_id' => $settings->id, 'order' => $order]);
        }
    }
}
