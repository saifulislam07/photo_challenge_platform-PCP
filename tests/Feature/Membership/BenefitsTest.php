<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\MembershipPlan;
use App\Models\PointsLogEntry;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\BenefitService;
use App\Services\ExhibitionSubmissionService;
use App\Support\Admin\SettingsManager;
use App\Support\Benefits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * What a membership grants, and what it deliberately does not.
 */
class BenefitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::clear();
    }

    private function benefits(): BenefitService
    {
        return $this->app->make(BenefitService::class);
    }

    /**
     * @param  array<string, int|bool>  $benefits
     */
    private function subscribed(array $benefits): User
    {
        $member = User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);

        UserSubscription::factory()
            ->for($member)
            ->for(MembershipPlan::factory(), 'plan')
            ->active()
            ->granting($benefits)
            ->create();

        return $member;
    }

    // -- resolution ----------------------------------------------------------

    public function test_a_member_without_a_subscription_has_nothing()
    {
        $member = User::factory()->create();

        $this->assertSame([], $this->benefits()->for($member));
        $this->assertFalse($this->benefits()->isSubscribed($member));
    }

    public function test_an_active_subscription_grants_its_benefits()
    {
        $member = $this->subscribed([Benefits::AD_FREE => true, Benefits::EXTRA_DRAFTS => 3]);

        $this->assertTrue($this->benefits()->has($member, Benefits::AD_FREE));
        $this->assertSame(3, $this->benefits()->amount($member, Benefits::EXTRA_DRAFTS));
    }

    /**
     * A lapsed subscription stops granting the moment it lapses, not whenever
     * the nightly sweep gets to it.
     */
    public function test_a_lapsed_subscription_grants_nothing_before_the_sweep()
    {
        $member = User::factory()->create();
        UserSubscription::factory()
            ->for($member)
            ->for(MembershipPlan::factory(), 'plan')
            ->lapsed()
            ->granting([Benefits::AD_FREE => true])
            ->create();

        $this->assertFalse($this->benefits()->has($member, Benefits::AD_FREE));
    }

    public function test_a_pending_subscription_grants_nothing()
    {
        $member = User::factory()->create();
        UserSubscription::factory()
            ->for($member)
            ->for(MembershipPlan::factory(), 'plan')
            ->granting([Benefits::AD_FREE => true])
            ->create();

        $this->assertFalse($this->benefits()->has($member, Benefits::AD_FREE));
    }

    /**
     * Buying a second plan must never take a benefit away, so integers add and
     * booleans are ORed.
     */
    public function test_two_overlapping_subscriptions_grant_the_better_of_each()
    {
        $member = User::factory()->create();

        foreach ([[Benefits::EXTRA_DRAFTS => 2], [Benefits::EXTRA_DRAFTS => 3, Benefits::AD_FREE => true]] as $set) {
            UserSubscription::factory()
                ->for($member)
                ->for(MembershipPlan::factory(), 'plan')
                ->active()
                ->granting($set)
                ->create();
        }

        $this->assertSame(5, $this->benefits()->amount($member, Benefits::EXTRA_DRAFTS));
        $this->assertTrue($this->benefits()->has($member, Benefits::AD_FREE));
    }

    /**
     * A benefit key nothing reads must not survive being stored.
     */
    public function test_unknown_benefits_are_discarded()
    {
        $member = $this->subscribed(['not_a_real_benefit' => true, Benefits::AD_FREE => true]);

        $this->assertArrayNotHasKey('not_a_real_benefit', $this->benefits()->for($member));
        $this->assertTrue($this->benefits()->has($member, Benefits::AD_FREE));
    }

    public function test_a_string_where_an_integer_belongs_is_coerced()
    {
        $this->assertSame(
            ['extra_drafts' => 3],
            Benefits::clean([Benefits::EXTRA_DRAFTS => '3']),
        );
    }

    public function test_a_negative_count_is_floored_at_zero()
    {
        $this->assertSame(
            ['extra_drafts' => 0],
            Benefits::clean([Benefits::EXTRA_DRAFTS => -5]),
        );
    }

    // -- ads -----------------------------------------------------------------

    public function test_a_visitor_sees_ads()
    {
        $this->assertTrue($this->benefits()->seesAds(null));
    }

    public function test_a_member_without_a_plan_sees_ads()
    {
        $this->assertTrue($this->benefits()->seesAds(User::factory()->create()));
    }

    public function test_an_ad_free_member_does_not()
    {
        $this->assertFalse(
            $this->benefits()->seesAds($this->subscribed([Benefits::AD_FREE => true])),
        );
    }

    // -- draft allowance -----------------------------------------------------

    public function test_extra_drafts_raise_the_exhibition_limit()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(3)->create();
        $member = $this->subscribed([Benefits::EXTRA_DRAFTS => 2]);
        $plain = User::factory()->create();

        $submissions = $this->app->make(ExhibitionSubmissionService::class);

        $this->assertSame(5, $submissions->remainingDrafts($exhibition, $member));
        $this->assertSame(3, $submissions->remainingDrafts($exhibition, $plain));
    }

    public function test_extra_drafts_are_consumed_like_any_other()
    {
        $exhibition = Exhibition::factory()->allowingDrafts(1)->create();
        $member = $this->subscribed([Benefits::EXTRA_DRAFTS => 1]);

        ExhibitionSubmission::factory()->for($member)->for($exhibition)->create();

        $submissions = $this->app->make(ExhibitionSubmissionService::class);

        $this->assertSame(1, $submissions->remainingDrafts($exhibition, $member));
        $this->assertTrue($submissions->canStartDraft($exhibition, $member));
    }

    /**
     * The site-wide default is a setting, and a benefit adds to whatever it
     * currently is rather than replacing it.
     */
    public function test_the_benefit_adds_to_the_site_default_rather_than_replacing_it()
    {
        $this->app->make(SettingsManager::class)->saveGroup(
            'exhibition',
            ['exhibition_max_drafts_per_user' => 10],
            ['exhibition_max_drafts_per_user' => 'integer'],
        );

        $exhibition = Exhibition::factory()->create(['max_drafts_per_user' => null]);
        $member = $this->subscribed([Benefits::EXTRA_DRAFTS => 2]);

        $this->assertSame(
            12,
            $this->app->make(ExhibitionSubmissionService::class)->draftAllowance($exhibition, $member),
        );
    }

    // -- what money cannot buy -----------------------------------------------

    /**
     * The line the whole feature is built around. A plan buys room to work,
     * never a better place on the board -- a leaderboard that can be bought is
     * worthless to everybody who did not.
     */
    public function test_no_benefit_can_touch_points_or_ranking()
    {
        foreach (array_keys(Benefits::all()) as $benefit) {
            $this->assertNotContains(
                $benefit,
                ['points', 'points_multiplier', 'rank', 'rank_boost', 'selection_priority'],
                "Benefits must never affect standing: {$benefit}",
            );
        }
    }

    public function test_a_subscription_awards_no_points()
    {
        $member = $this->subscribed([Benefits::AD_FREE => true]);

        $this->assertSame(0, PointsLogEntry::query()->where('user_id', $member->id)->count());
    }
}
