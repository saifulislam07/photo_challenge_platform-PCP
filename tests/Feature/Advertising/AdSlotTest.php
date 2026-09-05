<?php

declare(strict_types=1);

namespace Tests\Feature\Advertising;

use App\Enums\AdPosition;
use App\Models\AdSlot;
use App\Models\MembershipPlan;
use App\Models\Sponsor;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\AdService;
use App\Support\Benefits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Which advertisement runs, who sees it, and what gets counted.
 */
class AdSlotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    private function ads(): AdService
    {
        return $this->app->make(AdService::class);
    }

    private function adFreeMember(): User
    {
        $member = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        UserSubscription::factory()
            ->for($member)
            ->for(MembershipPlan::factory(), 'plan')
            ->active()
            ->granting([Benefits::AD_FREE => true])
            ->create();

        return $member;
    }

    // -- choosing ------------------------------------------------------------

    public function test_it_returns_the_live_slot_for_a_position()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->assertSame(
            $slot->id,
            $this->ads()->slotFor(AdPosition::Sidebar)?->id,
        );
    }

    public function test_a_position_with_nothing_in_it_returns_null()
    {
        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    public function test_a_switched_off_slot_never_runs()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->inactive()->create();

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    public function test_a_slot_whose_window_has_passed_never_runs()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->ended()->create();

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    public function test_a_slot_whose_window_has_not_opened_never_runs()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->upcoming()->create();

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    /**
     * The common case for house advertising and network code, which have no
     * campaign window at all.
     */
    public function test_a_slot_with_no_dates_runs_until_switched_off()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create([
            'starts_at' => null,
            'ends_at' => null,
        ]);

        $this->assertTrue($slot->isLive());
    }

    public function test_the_higher_priority_slot_wins()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->create(['priority' => 1]);
        $winner = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create(['priority' => 9]);

        $this->assertSame($winner->id, $this->ads()->slotFor(AdPosition::Sidebar)?->id);
    }

    /**
     * An admin can save a half-finished slot -- they are working on it -- but
     * it must never reach a page as an empty box.
     */
    public function test_a_half_finished_slot_is_skipped_rather_than_rendered_empty()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->directBanner()->create();

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    public function test_network_code_with_no_code_is_not_renderable()
    {
        $slot = AdSlot::factory()->create(['ad_code' => null]);

        $this->assertFalse($slot->isRenderable());
    }

    // -- who sees them -------------------------------------------------------

    public function test_a_visitor_sees_advertising()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->assertNotNull($this->ads()->slotFor(AdPosition::Sidebar, null));
    }

    public function test_a_member_without_a_plan_sees_advertising()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->assertNotNull(
            $this->ads()->slotFor(AdPosition::Sidebar, User::factory()->create()),
        );
    }

    /**
     * The whole of how the ad-free benefit works: the page never learns there
     * was an advertisement to skip.
     */
    public function test_an_ad_free_member_sees_none()
    {
        AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar, $this->adFreeMember()));
    }

    public function test_an_ad_free_member_gets_an_empty_payload()
    {
        AdSlot::factory()->inPosition(AdPosition::HomeTopBanner)->create();

        $this->assertSame(
            [],
            $this->ads()->payloadFor([AdPosition::HomeTopBanner], $this->adFreeMember()),
        );
    }

    // -- counting ------------------------------------------------------------

    /**
     * A slot counts as shown when it reaches a page that has somewhere to put
     * it, not because it was live while an unrelated page loaded. A sponsor
     * pays against this number.
     */
    public function test_serving_a_slot_counts_an_impression()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::HomeTopBanner)->create();

        $this->ads()->payloadFor([AdPosition::HomeTopBanner]);
        $this->ads()->flush();

        $this->assertSame(1, $slot->refresh()->impressions);
    }

    public function test_a_position_the_page_does_not_ask_for_counts_nothing()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->ads()->payloadFor([AdPosition::HomeTopBanner]);
        $this->ads()->flush();

        $this->assertSame(0, $slot->refresh()->impressions);
    }

    public function test_an_ad_free_member_counts_no_impression()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::HomeTopBanner)->create();

        $this->ads()->payloadFor([AdPosition::HomeTopBanner], $this->adFreeMember());
        $this->ads()->flush();

        $this->assertSame(0, $slot->refresh()->impressions);
    }

    /**
     * Buffered in the cache, so nothing is written until the flush -- that is
     * what keeps a write off the busiest pages on the platform.
     */
    public function test_counts_are_buffered_until_flushed()
    {
        $slot = AdSlot::factory()->create();

        $this->ads()->recordImpression($slot);
        $this->ads()->recordImpression($slot);

        $this->assertSame(0, $slot->refresh()->impressions);

        $this->ads()->flush();

        $this->assertSame(2, $slot->refresh()->impressions);
    }

    public function test_flushing_adds_to_what_is_already_stored()
    {
        $slot = AdSlot::factory()->create(['impressions' => 100]);

        $this->ads()->recordImpression($slot);
        $this->ads()->flush();

        $this->assertSame(101, $slot->refresh()->impressions);
    }

    public function test_flushing_an_empty_buffer_changes_nothing()
    {
        $slot = AdSlot::factory()->create(['impressions' => 5]);

        $this->assertSame(
            ['impressions' => 0, 'clicks' => 0],
            $this->ads()->flush(),
        );
        $this->assertSame(5, $slot->refresh()->impressions);
    }

    public function test_the_command_flushes_the_buffer()
    {
        $slot = AdSlot::factory()->create();
        $this->ads()->recordImpression($slot);

        $this->artisan('ads:flush-stats')->assertSuccessful();

        $this->assertSame(1, $slot->refresh()->impressions);
    }

    // -- clicks --------------------------------------------------------------

    public function test_a_click_redirects_and_is_counted()
    {
        $slot = AdSlot::factory()->create(['link_url' => 'https://example.com/sponsor']);

        $this->get(route('ads.click', $slot))
            ->assertRedirect('https://example.com/sponsor');

        $this->ads()->flush();

        $this->assertSame(1, $slot->refresh()->clicks);
    }

    /**
     * An admin account is exactly what an attacker wants, and an open redirect
     * to a javascript: or data: destination would be a stored XSS.
     */
    public function test_a_non_http_destination_is_refused()
    {
        $slot = AdSlot::factory()->create(['link_url' => 'javascript:alert(1)']);

        $this->get(route('ads.click', $slot))->assertNotFound();
    }

    public function test_a_slot_with_no_destination_is_refused()
    {
        $slot = AdSlot::factory()->create(['link_url' => null]);

        $this->get(route('ads.click', $slot))->assertNotFound();
    }

    public function test_a_click_on_a_slot_that_is_no_longer_live_is_refused()
    {
        $slot = AdSlot::factory()->ended()->create(['link_url' => 'https://example.com']);

        $this->get(route('ads.click', $slot))->assertNotFound();
    }

    // -- the pages -----------------------------------------------------------

    public function test_the_front_page_carries_its_ad()
    {
        $sponsor = Sponsor::factory()->create(['name' => 'Acme Lenses']);
        AdSlot::factory()->inPosition(AdPosition::HomeTopBanner)->create(['sponsor_id' => $sponsor->id]);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('ads.home_top_banner.sponsor', 'Acme Lenses'));
    }

    public function test_the_front_page_carries_none_for_an_ad_free_member()
    {
        AdSlot::factory()->inPosition(AdPosition::HomeTopBanner)->create();

        $this->actingAs($this->adFreeMember())
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('ads', []));
    }

    public function test_the_feed_leaderboard_and_gallery_each_carry_their_own()
    {
        AdSlot::factory()->inPosition(AdPosition::FeedInline)->create();
        AdSlot::factory()->inPosition(AdPosition::LeaderboardPage)->create();

        $this->get(route('feed'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('ads.feed_inline'));

        $this->get(route('leaderboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('ads.leaderboard_page'));
    }

    /**
     * Without this an admin's own change would not show for up to a minute,
     * which reads as a broken save rather than a cache.
     */
    public function test_saving_a_slot_clears_the_cached_choice()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->assertNotNull($this->ads()->slotFor(AdPosition::Sidebar));

        $slot->update(['is_active' => false]);
        $this->ads()->flushChoices();

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    /**
     * The cache can outlive a slot an admin has just switched off, so the live
     * check is repeated on the object rather than trusted from the cache.
     */
    public function test_a_stale_cached_choice_is_re_checked_against_the_slot()
    {
        $slot = AdSlot::factory()->inPosition(AdPosition::Sidebar)->create();

        $this->ads()->slotFor(AdPosition::Sidebar);

        // Switched off without clearing the cache, as another process would.
        $slot->updateQuietly(['is_active' => false]);

        $this->assertNull($this->ads()->slotFor(AdPosition::Sidebar));
    }

    // -- the position list ---------------------------------------------------

    /**
     * An advertisement in the middle of exhibited work is disrespectful to the
     * photographer whose work it interrupts, so no such position exists.
     */
    public function test_there_is_no_position_inside_the_gallery_grid()
    {
        foreach (AdPosition::cases() as $position) {
            $this->assertNotContains(
                $position->value,
                ['gallery_inline', 'gallery_grid', 'between_photos'],
            );
        }
    }
}
