<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\Admin\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\AdminTestCase;

/**
 * The admin shell as a whole (Phase 2): the breadcrumb trail, and the sidebar
 * menu reacting to the signed-in person's role.
 *
 * MenuManagerTest covers the filtering logic against a synthetic config tree.
 * This covers the thing an admin actually sees -- the seeded menu, rendered
 * through the real layout, for a real role. A permission renamed in one place
 * and not the other passes there and fails here.
 */
class AdminShellTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    // -- breadcrumbs --------------------------------------------------------

    public function test_a_page_renders_its_breadcrumb_trail()
    {
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('nk-breadcrumb', escape: false)
            ->assertSeeInOrder([__('Dashboard'), __('Users')]);
    }

    public function test_the_breadcrumb_links_every_step_except_the_current_page()
    {
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $html = $this->get(route('admin.users.create'))->assertOk()->getContent();

        // "Users" is a step above, so it is a link back to the listing; the
        // final crumb is where you already are and must not be one.
        $this->assertStringContainsString(route('admin.users.index'), (string) $html);
        $this->assertStringNotContainsString(
            '<a href="'.route('admin.users.create').'"',
            (string) $html,
        );
    }

    // -- role-driven menu ---------------------------------------------------

    public function test_an_editor_sees_content_items_but_not_the_settings_group()
    {
        $this->signInAs(RolePermissionSeeder::ROLE_EDITOR);

        $response = $this->get(route('admin.dashboard'))->assertOk();

        $response->assertSee(route('admin.pages.index'));
        $response->assertSee(route('admin.media.index'));

        // Editor holds none of the settings.* permissions, so the whole group
        // -- parent included -- drops out rather than rendering an empty menu.
        $response->assertDontSee(route('admin.settings.edit'));
        $response->assertDontSee(route('admin.roles.index'));
        $response->assertDontSee(route('admin.backups.index'));
    }

    public function test_an_admin_sees_the_settings_group()
    {
        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.settings.edit'))
            ->assertSee(route('admin.backups.index'));
    }

    /**
     * The protected role passes every check through the Gate::before() hook,
     * so it must see every item without being granted anything by name.
     */
    public function test_the_protected_role_sees_every_menu_item()
    {
        $this->signInAs((string) config('admin-kit.roles.protected_role'));

        $response = $this->get(route('admin.dashboard'))->assertOk();

        foreach ([
            'admin.users.index',
            'admin.pages.index',
            'admin.media.index',
            'admin.contact-messages.index',
            'admin.backups.index',
            'admin.settings.edit',
            'admin.roles.index',
            'admin.permissions.index',
            'admin.activity-log.index',
        ] as $name) {
            $response->assertSee(route($name));
        }
    }

    public function test_a_member_with_no_admin_permissions_sees_only_the_dashboard()
    {
        $this->signInAs((string) config('admin-kit.roles.member_role'));

        $response = $this->get(route('admin.dashboard'))->assertOk();

        $response->assertDontSee(route('admin.users.index'));
        $response->assertDontSee(route('admin.settings.edit'));
    }

    /**
     * Menu items come from config('admin-kit.menu.items'), so a project adds
     * one by editing that array -- no view changes. This is the property the
     * whole config-driven design exists for.
     */
    public function test_a_menu_item_added_to_the_config_appears_without_touching_a_view()
    {
        Route::middleware((array) config('admin-kit.route.middleware'))
            ->get('/admin/_reports', fn () => 'ok')
            ->name('admin.reports.index');

        config(['admin-kit.menu.items' => [
            ...config('admin-kit.menu.items'),
            ['label' => 'Reports', 'icon' => 'file-text', 'route' => 'admin.reports.index'],
        ]]);

        $this->signInAs(RolePermissionSeeder::ROLE_ADMIN);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Reports');
    }
}
