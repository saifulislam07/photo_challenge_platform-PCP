<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Sponsor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sponsor>
 */
class SponsorFactory extends Factory
{
    protected $model = Sponsor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'website' => fake()->url(),
            'notes' => null,
            'contract_starts_on' => CarbonImmutable::now()->subMonth(),
            'contract_ends_on' => CarbonImmutable::now()->addMonths(11),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'contract_starts_on' => CarbonImmutable::now()->subYear(),
            'contract_ends_on' => CarbonImmutable::now()->subMonth(),
        ]);
    }
}
