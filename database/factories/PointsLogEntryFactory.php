<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PointsReason;
use App\Models\PointsLogEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointsLogEntry>
 */
class PointsLogEntryFactory extends Factory
{
    protected $model = PointsLogEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'points' => 10,
            'reason' => PointsReason::DailyUpload,
            'related_type' => null,
            'related_id' => null,
        ];
    }

    public function worth(int $points): static
    {
        return $this->state(fn (array $attributes): array => ['points' => $points]);
    }

    public function because(PointsReason $reason): static
    {
        return $this->state(fn (array $attributes): array => ['reason' => $reason]);
    }
}
