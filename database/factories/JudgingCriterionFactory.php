<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Exhibition;
use App\Models\JudgingCriterion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JudgingCriterion>
 */
class JudgingCriterionFactory extends Factory
{
    protected $model = JudgingCriterion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exhibition_id' => Exhibition::factory(),
            'name' => fake()->randomElement(['Composition', 'Story', 'Technical quality', 'Impact']),
            'description' => null,
            'max_score' => 10,
            'weight' => 1,
            'position' => 0,
        ];
    }

    public function outOf(int $max): static
    {
        return $this->state(fn (array $attributes): array => ['max_score' => $max]);
    }

    public function weighing(int $weight): static
    {
        return $this->state(fn (array $attributes): array => ['weight' => $weight]);
    }
}
