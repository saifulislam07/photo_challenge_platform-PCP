<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SubmissionStatus;
use App\Models\Exhibition;
use App\Models\ExhibitionSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExhibitionSubmission>
 */
class ExhibitionSubmissionFactory extends Factory
{
    protected $model = ExhibitionSubmission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exhibition_id' => Exhibition::factory(),
            'user_id' => User::factory(),
            'caption' => fake()->optional()->sentence(),
            'status' => SubmissionStatus::Draft,
            'submitted_at' => null,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SubmissionStatus::Submitted,
            'submitted_at' => CarbonImmutable::now(),
        ]);
    }
}
