<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserSubscription;
use App\Support\Benefits;
use Carbon\CarbonImmutable;

/**
 * What a member is currently entitled to.
 *
 * One place asks "does this member have this benefit", so that the draft
 * limit, the ad slots and the profile page cannot drift apart on the answer.
 *
 * Benefits are read off the *subscription*, not the plan. The subscription
 * copied them at purchase, so editing a plan today does not change what
 * somebody bought last month -- in either direction.
 */
class BenefitService
{
    /**
     * Every benefit from every subscription currently in force.
     *
     * Merged rather than "the newest wins": a member holding two overlapping
     * subscriptions should get the better of each, and integers add. Anything
     * else would mean buying a second plan could take a benefit away.
     *
     * @return array<string, int|bool>
     */
    public function for(User $user, ?CarbonImmutable $at = null): array
    {
        $granted = [];

        $subscriptions = UserSubscription::query()
            ->where('user_id', $user->getKey())
            ->current($at)
            ->get();

        foreach ($subscriptions as $subscription) {
            foreach (Benefits::clean($subscription->benefits ?? []) as $key => $value) {
                if (is_bool($value)) {
                    $granted[$key] = ($granted[$key] ?? false) || $value;

                    continue;
                }

                $granted[$key] = (int) ($granted[$key] ?? 0) + $value;
            }
        }

        return $granted;
    }

    public function has(User $user, string $benefit, ?CarbonImmutable $at = null): bool
    {
        $value = $this->for($user, $at)[$benefit] ?? false;

        return is_bool($value) ? $value : $value > 0;
    }

    public function amount(User $user, string $benefit, ?CarbonImmutable $at = null): int
    {
        $value = $this->for($user, $at)[$benefit] ?? 0;

        return is_bool($value) ? (int) $value : $value;
    }

    /**
     * Whether ad slots should render for this member.
     *
     * A visitor is not premium, so a null user sees ads -- which is also the
     * behaviour the component wants when nobody is signed in.
     */
    public function seesAds(?User $user): bool
    {
        return $user === null || ! $this->has($user, Benefits::AD_FREE);
    }

    public function isSubscribed(User $user, ?CarbonImmutable $at = null): bool
    {
        return UserSubscription::query()
            ->where('user_id', $user->getKey())
            ->current($at)
            ->exists();
    }
}
