<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MembershipPlan;
use App\Support\Benefits;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MembershipPlan>
 */
class MembershipPlanFactory extends Factory
{
    protected $model = MembershipPlan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            // Minor units: 499.00 BDT.
            'price' => 49900,
            'currency' => 'BDT',
            'duration_days' => 30,
            'benefits' => [
                Benefits::EXTRA_DRAFTS => 3,
                Benefits::AD_FREE => true,
            ],
            'is_active' => true,
            'position' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }

    /**
     * @param  array<string, int|bool>  $benefits
     */
    public function granting(array $benefits): static
    {
        return $this->state(fn (array $attributes): array => ['benefits' => $benefits]);
    }

    public function lasting(int $days): static
    {
        return $this->state(fn (array $attributes): array => ['duration_days' => $days]);
    }
}
