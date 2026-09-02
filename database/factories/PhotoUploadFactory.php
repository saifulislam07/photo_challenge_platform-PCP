<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PhotoUploadStatus;
use App\Models\PhotoUpload;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PhotoUpload>
 */
class PhotoUploadFactory extends Factory
{
    protected $model = PhotoUpload::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $on = CarbonImmutable::now()->startOfDay();

        return [
            'user_id' => User::factory(),
            'upload_calendar_id' => null,
            'caption' => fake()->optional()->sentence(),
            'uploaded_on' => $on,
            'uploaded_at' => $on->addHours(9),
            'status' => PhotoUploadStatus::Approved,
        ];
    }

    public function on(CarbonImmutable|string $date): static
    {
        $date = CarbonImmutable::parse($date)->startOfDay();

        return $this->state(fn (array $attributes): array => [
            'uploaded_on' => $date,
            'uploaded_at' => $date->addHours(9),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => PhotoUploadStatus::Rejected]);
    }
}
