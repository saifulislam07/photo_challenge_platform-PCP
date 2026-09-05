<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MembershipPlan;
use App\Models\UserSubscription;
use App\Services\BenefitService;
use App\Services\Payments\PaymentGateway;
use App\Services\SubscriptionService;
use App\Support\Benefits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * Buying a membership, and coming back from the gateway.
 *
 * The pricing page is public -- somebody deciding whether to join should be
 * able to see what it costs without an account. Everything that writes needs
 * one.
 */
class MembershipController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly BenefitService $benefits,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Membership', [
            'plans' => MembershipPlan::query()
                ->active()
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->map(fn (MembershipPlan $plan): array => [
                    'slug' => $plan->slug,
                    'name' => $plan->name,
                    'description' => $plan->description,
                    'price' => $plan->formattedPrice(),
                    'currency' => $plan->currency,
                    'duration_days' => $plan->duration_days,
                    'benefits' => $plan->cleanBenefits(),
                ])
                ->all(),
            'catalogue' => Benefits::all(),
            // Null for a visitor: the page then sells rather than reporting on
            // a membership they do not have.
            'current' => $user === null ? null : $this->currentFor($request),
        ]);
    }

    /**
     * Start a purchase and hand the member to the gateway.
     */
    public function checkout(Request $request, MembershipPlan $plan): RedirectResponse|SymfonyRedirect
    {
        abort_unless($plan->is_active, 404);

        $result = $this->subscriptions->begin($request->user(), $plan);

        if (! $result->successful || $result->redirectUrl === null) {
            return back()->withErrors([
                'membership' => $result->message ?? __('We could not start that payment. Please try again.'),
            ]);
        }

        // away(), not redirect(): the gateway is a different origin, and
        // Laravel's route-aware redirect would try to resolve it as one of
        // ours.
        return redirect()->away($result->redirectUrl);
    }

    /**
     * Where the gateway sends the member back.
     *
     * The query string is evidence of nothing -- it arrives over the open
     * internet with whatever values its sender chose. The driver's verify()
     * asks the gateway itself, and only that answer settles anything.
     */
    public function callback(Request $request, PaymentGateway $gateway): RedirectResponse
    {
        $result = $gateway->verify($request);
        $subscription = $this->subscriptions->settle($result);

        if ($subscription === null) {
            return to_route('membership.index')->withErrors([
                'membership' => __('We could not match that payment to an order.'),
            ]);
        }

        if (! $result->successful) {
            return to_route('membership.index')->withErrors([
                'membership' => $result->message ?? __('The payment was not completed.'),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Your membership is active.')]);

        return to_route('subscription.edit');
    }

    /**
     * The member's own subscription page.
     */
    public function show(Request $request): Response
    {
        return Inertia::render('settings/Subscription', [
            'current' => $this->currentFor($request),
            'history' => UserSubscription::query()
                ->where('user_id', $request->user()->getKey())
                ->with('plan')
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn (UserSubscription $subscription): array => [
                    'id' => $subscription->id,
                    'plan' => $subscription->plan->name,
                    'status' => $subscription->status->value,
                    'status_label' => $subscription->status->label(),
                    'starts_at' => $subscription->starts_at?->toIso8601String(),
                    'ends_at' => $subscription->ends_at?->toIso8601String(),
                ])
                ->all(),
            'catalogue' => Benefits::all(),
        ]);
    }

    public function cancel(Request $request, UserSubscription $subscription): RedirectResponse
    {
        // 404 rather than 403: whether a given subscription id exists is not
        // something a stranger should be able to probe for.
        abort_unless($subscription->user_id === $request->user()->getKey(), 404);

        $this->subscriptions->cancel($subscription);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Cancelled. Your benefits run to the end of the term you paid for.'),
        ]);

        return to_route('subscription.edit');
    }

    /**
     * What the member currently holds, benefits included.
     *
     * @return array<string, mixed>|null
     */
    private function currentFor(Request $request): ?array
    {
        $user = $request->user();

        $subscription = UserSubscription::query()
            ->where('user_id', $user->getKey())
            ->current()
            ->with('plan')
            ->orderByDesc('ends_at')
            ->first();

        if ($subscription === null) {
            return null;
        }

        return [
            'id' => $subscription->id,
            'plan' => $subscription->plan->name,
            'status' => $subscription->status->value,
            'status_label' => $subscription->status->label(),
            'ends_at' => $subscription->ends_at?->toIso8601String(),
            // Resolved across every subscription in force, not read off this
            // one: two overlapping memberships grant the better of each.
            'benefits' => $this->benefits->for($user),
        ];
    }
}
