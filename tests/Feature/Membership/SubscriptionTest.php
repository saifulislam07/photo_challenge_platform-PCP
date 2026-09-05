<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Payments\PaymentResult;
use App\Services\SubscriptionService;
use App\Support\Benefits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Buying a membership, and the states it moves through.
 */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function service(): SubscriptionService
    {
        return $this->app->make(SubscriptionService::class);
    }

    private function member(): User
    {
        return User::factory()->create(['email_verified_at' => CarbonImmutable::now()]);
    }

    // -- starting a purchase -------------------------------------------------

    /**
     * The row exists before the member ever reaches the gateway: gateways call
     * back before the browser returns, and without a row already written there
     * is nothing for the callback to find.
     */
    public function test_beginning_a_purchase_writes_a_pending_subscription_and_payment()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->create();

        $result = $this->service()->begin($member, $plan);

        $this->assertTrue($result->successful);

        $subscription = UserSubscription::query()->firstOrFail();
        $this->assertSame(SubscriptionStatus::Pending, $subscription->status);

        $payment = Payment::query()->firstOrFail();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame($plan->price, $payment->amount);
    }

    /**
     * A plan edited later must not change what somebody already paid for.
     */
    public function test_benefits_are_copied_at_purchase_not_referenced()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->granting([Benefits::EXTRA_DRAFTS => 3])->create();

        $this->service()->begin($member, $plan);
        $plan->update(['benefits' => [Benefits::EXTRA_DRAFTS => 99]]);

        $this->assertSame(
            3,
            UserSubscription::query()->firstOrFail()->benefits[Benefits::EXTRA_DRAFTS],
        );
    }

    // -- settling ------------------------------------------------------------

    public function test_a_successful_settlement_activates_the_subscription()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->lasting(30)->create();

        $result = $this->service()->begin($member, $plan);
        $subscription = $this->service()->settle(PaymentResult::success($result->reference));

        $this->assertNotNull($subscription);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertNotNull($subscription->ends_at);
        $this->assertTrue($subscription->isCurrent());
    }

    /**
     * Gateways retry webhooks, members refresh callback pages, and a browser
     * return can race a webhook for the same payment. Settling twice must not
     * extend a membership twice.
     */
    public function test_settling_twice_does_not_extend_the_term_twice()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->lasting(30)->create();

        $result = $this->service()->begin($member, $plan);

        $first = $this->service()->settle(PaymentResult::success($result->reference));
        $endsAt = $first?->ends_at;

        $second = $this->service()->settle(PaymentResult::success($result->reference));

        $this->assertEquals($endsAt, $second?->ends_at);
        $this->assertSame(1, Payment::query()->where('status', PaymentStatus::Paid)->count());
    }

    public function test_a_failed_settlement_marks_both_rows_failed()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->create();

        $result = $this->service()->begin($member, $plan);
        $subscription = $this->service()->settle(PaymentResult::failure($result->reference, 'Declined'));

        $this->assertSame(SubscriptionStatus::Failed, $subscription?->status);
        $this->assertSame(PaymentStatus::Failed, Payment::query()->firstOrFail()->status);
    }

    /**
     * A reference nobody ordered against settles nothing, rather than throwing
     * or creating a subscription out of thin air.
     */
    public function test_an_unknown_reference_settles_nothing()
    {
        $this->assertNull($this->service()->settle(PaymentResult::success('never-seen')));
        $this->assertSame(0, UserSubscription::query()->count());
    }

    // -- stacking ------------------------------------------------------------

    /**
     * A member who renews three days early keeps those three days. Starting
     * the new term from today would quietly charge them for time they had
     * already paid for.
     */
    public function test_renewing_early_stacks_onto_the_time_already_bought()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->lasting(30)->create();

        $existing = UserSubscription::factory()->for($member)->for($plan, 'plan')->active()->create([
            'ends_at' => CarbonImmutable::now()->addDays(3),
        ]);

        $result = $this->service()->begin($member, $plan);
        $renewed = $this->service()->settle(PaymentResult::success($result->reference));

        $this->assertNotNull($renewed?->ends_at);
        $this->assertTrue(
            $renewed->ends_at->greaterThan($existing->ends_at->addDays(29)),
            'The new term should start where the old one ends.',
        );
    }

    public function test_a_first_purchase_starts_from_today()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->lasting(30)->create();

        $result = $this->service()->begin($member, $plan);
        $subscription = $this->service()->settle(PaymentResult::success($result->reference));

        $this->assertEqualsWithDelta(
            30,
            CarbonImmutable::now()->diffInDays($subscription?->ends_at),
            1,
        );
    }

    // -- expiry and cancellation ---------------------------------------------

    /**
     * isCurrent() checks the clock, so a lapsed membership stops granting
     * benefits the moment it lapses rather than when the sweep runs.
     */
    public function test_a_lapsed_subscription_is_not_current_before_the_sweep_runs()
    {
        $subscription = UserSubscription::factory()->lapsed()->create();

        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertFalse($subscription->isCurrent());
    }

    public function test_the_sweep_marks_lapsed_subscriptions_expired()
    {
        UserSubscription::factory()->lapsed()->create();
        UserSubscription::factory()->active()->create();

        $this->artisan('subscriptions:expire')->assertSuccessful();

        $this->assertSame(1, UserSubscription::query()->where('status', SubscriptionStatus::Expired)->count());
        $this->assertSame(1, UserSubscription::query()->where('status', SubscriptionStatus::Active)->count());
    }

    /**
     * Somebody who cancels has paid to the end of their term, and taking the
     * remainder away would be theft.
     */
    public function test_cancelling_leaves_the_end_date_alone()
    {
        $subscription = UserSubscription::factory()->active()->create();
        $endsAt = $subscription->ends_at;

        $cancelled = $this->service()->cancel($subscription);

        $this->assertSame(SubscriptionStatus::Cancelled, $cancelled->status);
        $this->assertEquals($endsAt, $cancelled->ends_at);
    }

    // -- the pages -----------------------------------------------------------

    public function test_the_pricing_page_is_public()
    {
        MembershipPlan::factory()->create(['name' => 'Supporter']);

        $this->get(route('membership.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Membership')
                ->has('plans', 1)
                ->where('plans.0.name', 'Supporter')
                ->where('current', null));
    }

    public function test_inactive_plans_are_not_on_sale()
    {
        MembershipPlan::factory()->inactive()->create();

        $this->get(route('membership.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('plans', 0));
    }

    public function test_an_inactive_plan_cannot_be_bought()
    {
        $plan = MembershipPlan::factory()->inactive()->create();

        $this->actingAs($this->member())
            ->post(route('membership.checkout', $plan))
            ->assertNotFound();

        $this->assertSame(0, UserSubscription::query()->count());
    }

    public function test_a_guest_cannot_start_a_purchase()
    {
        $plan = MembershipPlan::factory()->create();

        $this->post(route('membership.checkout', $plan))->assertRedirect(route('login'));
    }

    public function test_the_subscription_page_shows_the_current_plan()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->create(['name' => 'Supporter']);
        UserSubscription::factory()->for($member)->for($plan, 'plan')->active()->granting([
            Benefits::AD_FREE => true,
        ])->create();

        $this->actingAs($member)
            ->get(route('subscription.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/Subscription')
                ->where('current.plan', 'Supporter')
                ->where('current.benefits.'.Benefits::AD_FREE, true));
    }

    /**
     * 404 rather than 403: whether a given subscription id exists is not
     * something a stranger should be able to probe for.
     */
    public function test_a_member_cannot_cancel_somebody_elses_subscription()
    {
        $subscription = UserSubscription::factory()->active()->create();

        $this->actingAs($this->member())
            ->post(route('subscription.cancel', $subscription))
            ->assertNotFound();

        $this->assertSame(
            SubscriptionStatus::Active,
            $subscription->refresh()->status,
        );
    }

    // -- the whole flow ------------------------------------------------------

    public function test_a_member_can_buy_a_plan_end_to_end()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->lasting(30)->create();

        // The fake gateway redirects straight back to the callback.
        $response = $this->actingAs($member)->post(route('membership.checkout', $plan));
        $response->assertRedirect();

        $this->actingAs($member)
            ->get(route('membership.callback', [
                'gateway' => 'fake',
                'paymentID' => Payment::query()->firstOrFail()->reference,
            ]))
            ->assertRedirect(route('subscription.edit'));

        $this->assertTrue(
            UserSubscription::query()->firstOrFail()->isCurrent(),
        );
    }

    /**
     * The session can lapse while the member is on the gateway's own page.
     * Losing a completed payment to a login redirect would be the worst
     * possible bug here.
     */
    public function test_the_callback_works_without_a_session()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->create();
        $this->service()->begin($member, $plan);

        $this->get(route('membership.callback', [
            'gateway' => 'fake',
            'paymentID' => Payment::query()->firstOrFail()->reference,
        ]))->assertRedirect();

        $this->assertTrue(UserSubscription::query()->firstOrFail()->isCurrent());
    }

    public function test_a_declined_payment_leaves_the_member_unsubscribed()
    {
        $member = $this->member();
        $plan = MembershipPlan::factory()->create();
        $this->service()->begin($member, $plan);

        $this->get(route('membership.callback', [
            'gateway' => 'fake',
            'paymentID' => Payment::query()->firstOrFail()->reference,
            'fail' => '1',
        ]))->assertRedirect(route('membership.index'));

        $this->assertFalse(UserSubscription::query()->firstOrFail()->isCurrent());
    }
}
