<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserSubscription>
 */
class UserSubscriptionFactory extends Factory
{
    protected $model = UserSubscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'membership_plan_id' => MembershipPlan::factory(),
            'status' => SubscriptionStatus::Pending,
            'starts_at' => null,
            'ends_at' => null,
            'benefits' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SubscriptionStatus::Active,
            'starts_at' => CarbonImmutable::now()->subDay(),
            'ends_at' => CarbonImmutable::now()->addDays(29),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SubscriptionStatus::Expired,
            'starts_at' => CarbonImmutable::now()->subDays(60),
            'ends_at' => CarbonImmutable::now()->subDays(30),
        ]);
    }

    /**
     * Active by status but past its end date -- the state the nightly sweep
     * has not caught up with yet, and the one benefits must already refuse.
     */
    public function lapsed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SubscriptionStatus::Active,
            'starts_at' => CarbonImmutable::now()->subDays(60),
            'ends_at' => CarbonImmutable::now()->subHour(),
        ]);
    }

    /**
     * @param  array<string, int|bool>  $benefits
     */
    public function granting(array $benefits): static
    {
        return $this->state(fn (array $attributes): array => ['benefits' => $benefits]);
    }
}
