<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ExhibitionSubmission;
use App\Models\JudgeScore;
use App\Models\JudgingCriterion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JudgeScore>
 */
class JudgeScoreFactory extends Factory
{
    protected $model = JudgeScore::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'exhibition_submission_id' => ExhibitionSubmission::factory(),
            'judge_id' => User::factory(),
            'judging_criterion_id' => JudgingCriterion::factory(),
            'score' => fake()->numberBetween(1, 10),
            'comment' => null,
        ];
    }

    public function scoring(int $score): static
    {
        return $this->state(fn (array $attributes): array => ['score' => $score]);
    }
}
