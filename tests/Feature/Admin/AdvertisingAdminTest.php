<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AdPosition;
use App\Enums\AdType;
use App\Models\AdSlot;
use App\Models\Exhibition;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\AdService;
use Database\Seeders\Admin\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\AdminTestCase;

/**
 * The admin side of advertising: sponsors, slots, and who may touch them.
 */
class AdvertisingAdminTest extends AdminTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
        $this->seed(RolePermissionSeeder::class);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole((string) config('admin-kit.roles.protected_role'));

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(RolePermissionSeeder::ROLE_ADMIN);

        return $user;
    }

    // -- permissions ---------------------------------------------------------

    /**
     * ad_code is raw markup injected into every public page in its position,
     * which is a higher bar than recording who is paying for it. The admin
     * role manages sponsors; only super-admin manages ad code.
     */
    public function test_the_admin_role_manages_sponsors_but_not_ad_slots()
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.sponsors.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.ad-slots.index'))->assertForbidden();
    }

    public function test_a_super_admin_manages_both()
    {
        $super = $this->superAdmin();

        $this->actingAs($super)->get(route('admin.sponsors.index'))->assertOk();
        $this->actingAs($super)->get(route('admin.ad-slots.index'))->assertOk();
    }

    public function test_a_member_reaches_neither()
    {
        $this->get(route('admin.sponsors.index'))->assertRedirect();
        $this->get(route('admin.ad-slots.index'))->assertRedirect();
    }

    // -- sponsors ------------------------------------------------------------

    public function test_an_admin_can_create_a_sponsor()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.sponsors.store'), [
                'name' => 'Acme Lenses',
                'website' => 'https://acme.example',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.sponsors.index'));

        $this->assertSame('acme-lenses', Sponsor::query()->firstOrFail()->slug);
    }

    public function test_a_sponsor_can_be_linked_to_exhibitions()
    {
        $exhibition = Exhibition::factory()->create();

        $this->actingAs($this->superAdmin())
            ->post(route('admin.sponsors.store'), [
                'name' => 'Acme Lenses',
                'exhibitions' => [$exhibition->id],
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Sponsor::query()->firstOrFail()->exhibitions()->count());
    }

    public function test_a_contract_ending_before_it_starts_is_rejected()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.sponsors.store'), [
                'name' => 'Acme Lenses',
                'contract_starts_on' => '2026-06-01',
                'contract_ends_on' => '2026-01-01',
            ])
            ->assertSessionHasErrors('contract_ends_on');
    }

    /**
     * Ad slots point at the sponsor with nullOnDelete, so removing one leaves
     * its banners running unattributed rather than silently taking them off
     * every page.
     */
    public function test_removing_a_sponsor_leaves_its_ad_slots_running()
    {
        $sponsor = Sponsor::factory()->create();
        $slot = AdSlot::factory()->create(['sponsor_id' => $sponsor->id]);

        $this->actingAs($this->superAdmin())
            ->delete(route('admin.sponsors.destroy', $sponsor))
            ->assertRedirect(route('admin.sponsors.index'));

        $slot->refresh();

        $this->assertNull($slot->sponsor_id);
        $this->assertTrue($slot->isLive());
    }

    // -- ad slots ------------------------------------------------------------

    public function test_an_admin_can_create_an_ad_slot()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.ad-slots.store'), [
                'name' => 'Front page banner',
                'position' => AdPosition::HomeTopBanner->value,
                'type' => AdType::AdSense->value,
                'ad_code' => '<div>ad</div>',
                'is_active' => '1',
                'priority' => 5,
            ])
            ->assertRedirect(route('admin.ad-slots.index'));

        $this->assertSame(AdPosition::HomeTopBanner, AdSlot::query()->firstOrFail()->position);
    }

    /**
     * Enum-backed, so a hand-posted position cannot create a slot no page will
     * ever render.
     */
    public function test_an_unknown_position_is_rejected()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.ad-slots.store'), [
                'name' => 'Nowhere',
                'position' => 'somewhere_else',
                'type' => AdType::AdSense->value,
            ])
            ->assertSessionHasErrors('position');
    }

    /**
     * A javascript: or data: destination stored here would be a stored XSS,
     * and the same check exists in the redirect controller.
     */
    public function test_a_non_http_destination_is_rejected()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.ad-slots.store'), [
                'name' => 'Banner',
                'position' => AdPosition::Sidebar->value,
                'type' => AdType::DirectBanner->value,
                'link_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('link_url');
    }

    public function test_an_end_before_its_start_is_rejected()
    {
        $this->actingAs($this->superAdmin())
            ->post(route('admin.ad-slots.store'), [
                'name' => 'Banner',
                'position' => AdPosition::Sidebar->value,
                'type' => AdType::AdSense->value,
                'ad_code' => '<div>ad</div>',
                'starts_at' => '2026-06-01 00:00',
                'ends_at' => '2026-01-01 00:00',
            ])
            ->assertSessionHasErrors('ends_at');
    }

    /**
     * Without this the admin's own change would not show for up to a minute,
     * which reads as a broken save rather than a cache.
     */
    public function test_saving_a_slot_clears_the_cached_choice()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        // Warm the cache the way a page render would.
        $this->app->make(AdService::class)->slotFor(AdPosition::Sidebar);

        $this->actingAs($this->superAdmin())
            ->put(route('admin.ad-slots.update', $slot), [
                'name' => $slot->name,
                'position' => AdPosition::Sidebar->value,
                'type' => AdType::AdSense->value,
                'ad_code' => $slot->ad_code,
                // is_active omitted: an unticked checkbox sends nothing.
            ])
            ->assertRedirect(route('admin.ad-slots.index'));

        $this->assertNull(Cache::get('ads:slot:'.AdPosition::Sidebar->value));
    }

    public function test_removing_a_slot_takes_it_off_the_pages()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::HomeTopBanner)->create();

        $this->actingAs($this->superAdmin())
            ->delete(route('admin.ad-slots.destroy', $slot))
            ->assertRedirect(route('admin.ad-slots.index'));

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('ads', []));
    }

    // -- the listing pages render -------------------------------------------

    public function test_the_forms_render()
    {
        $super = $this->superAdmin();
        $sponsor = Sponsor::factory()->create();
        $slot = AdSlot::factory()->create();

        $this->actingAs($super)->get(route('admin.sponsors.create'))->assertOk();
        $this->actingAs($super)->get(route('admin.sponsors.edit', $sponsor))->assertOk();
        $this->actingAs($super)->get(route('admin.ad-slots.create'))->assertOk();
        $this->actingAs($super)->get(route('admin.ad-slots.edit', $slot))->assertOk();
    }
}
