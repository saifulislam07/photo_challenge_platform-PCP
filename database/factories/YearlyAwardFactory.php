<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\YearlyAward;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<YearlyAward>
 */
class YearlyAwardFactory extends Factory
{
    protected $model = YearlyAward::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'year' => (int) CarbonImmutable::now()->format('Y'),
            'user_id' => User::factory(),
            'title' => fake()->unique()->randomElement([
                'Photographer of the Year',
                'Most Improved',
                'Best Newcomer',
                'Portfolio Award',
            ]),
            'description' => null,
            'position' => 0,
        ];
    }

    public function forYear(int $year): static
    {
        return $this->state(fn (array $attributes): array => ['year' => $year]);
    }
}
