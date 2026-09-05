<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\MembershipPlan;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserSubscription;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Buying, activating and expiring a membership.
 *
 * Every state change lives here rather than in the controller, because the
 * same transitions have to be reachable from three places that look nothing
 * alike: a browser returning from a gateway, a webhook arriving out of band,
 * and an admin fixing something by hand.
 */
class SubscriptionService
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * Start a purchase: a pending subscription, and a gateway attempt for it.
     *
     * The subscription row exists before the member ever reaches the gateway.
     * That is deliberate -- gateways call back before the browser returns, and
     * without a row already written there is nothing for the callback to find.
     */
    public function begin(User $user, MembershipPlan $plan): PaymentResult
    {
        $subscription = UserSubscription::query()->create([
            'user_id' => $user->getKey(),
            'membership_plan_id' => $plan->getKey(),
            'status' => SubscriptionStatus::Pending,
            // Copied, not referenced: a plan edited later must not change what
            // somebody already paid for.
            'benefits' => $plan->cleanBenefits(),
        ]);

        $result = $this->gateway->begin($subscription);

        Payment::query()->create([
            'user_subscription_id' => $subscription->getKey(),
            'gateway' => $this->gateway->name(),
            'reference' => $result->reference,
            'amount' => $plan->price,
            'currency' => $plan->currency,
            'status' => $result->successful ? PaymentStatus::Pending : PaymentStatus::Failed,
            'payload' => $result->payload,
        ]);

        if (! $result->successful) {
            $subscription->update(['status' => SubscriptionStatus::Failed]);
        }

        return $result;
    }

    /**
     * Settle a verified gateway result.
     *
     * Idempotent, and that is the point: gateways retry webhooks, members
     * refresh callback pages, and a browser return can race a webhook for the
     * same payment. Settling twice must not extend a membership twice.
     */
    public function settle(PaymentResult $result): ?UserSubscription
    {
        $payment = Payment::query()
            ->where('gateway', $this->gateway->name())
            ->where('reference', $result->reference)
            ->with('subscription.plan')
            ->first();

        if ($payment === null) {
            return null;
        }

        $subscription = $payment->subscription;

        if ($subscription === null) {
            return null;
        }

        // Already settled. Return the subscription so the caller can still
        // show the member their receipt, but change nothing.
        if ($payment->status === PaymentStatus::Paid) {
            return $subscription;
        }

        if (! $result->successful) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'payload' => $result->payload,
            ]);
            $subscription->update(['status' => SubscriptionStatus::Failed]);

            return $subscription;
        }

        return DB::transaction(function () use ($payment, $subscription, $result): UserSubscription {
            $payment->update([
                'status' => PaymentStatus::Paid,
                'payload' => $result->payload,
                'paid_at' => CarbonImmutable::now(),
            ]);

            return $this->activate($subscription);
        });
    }

    /**
     * Turn a paid subscription on, stacking onto any time already bought.
     *
     * A member who renews three days early keeps those three days. Starting
     * the new term from today instead would quietly charge them for time they
     * had already paid for, which is the kind of thing that gets noticed once
     * and remembered for a long time.
     */
    public function activate(UserSubscription $subscription, ?CarbonImmutable $at = null): UserSubscription
    {
        $at ??= CarbonImmutable::now();
        $days = $subscription->plan->duration_days;

        $existing = UserSubscription::query()
            ->where('user_id', $subscription->user_id)
            ->whereKeyNot($subscription->getKey())
            ->current($at)
            ->orderByDesc('ends_at')
            ->first();

        $from = $existing?->ends_at !== null && $existing->ends_at->greaterThan($at)
            ? $existing->ends_at
            : $at;

        $subscription->update([
            'status' => SubscriptionStatus::Active,
            'starts_at' => $at,
            'ends_at' => $from->addDays($days),
        ]);

        return $subscription->refresh();
    }

    /**
     * Mark subscriptions whose term has run out.
     *
     * Housekeeping, not enforcement: isCurrent() already checks the clock, so
     * a lapsed subscription stops granting benefits the moment it lapses
     * rather than whenever this next runs. This exists so the admin panel and
     * the member's own settings page show the truth.
     */
    public function expireLapsed(?CarbonImmutable $at = null): int
    {
        $at ??= CarbonImmutable::now();

        return UserSubscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $at)
            ->update(['status' => SubscriptionStatus::Expired]);
    }

    public function cancel(UserSubscription $subscription): UserSubscription
    {
        // The end date is left alone: somebody who cancels has paid to the end
        // of their term, and taking the remainder away would be theft.
        $subscription->update(['status' => SubscriptionStatus::Cancelled]);

        return $subscription->refresh();
    }
}
