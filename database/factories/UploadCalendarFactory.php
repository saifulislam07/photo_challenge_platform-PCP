<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\UploadCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UploadCalendar>
 */
class UploadCalendarFactory extends Factory
{
    protected $model = UploadCalendar::class;

    /**
     * Defaults to a window that covers today, because that is the state most
     * tests need in order to upload anything at all.
     *
     * Point values are left null so the factory inherits whatever the site
     * default is -- a test that cares about a specific value says so.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'theme' => fake()->words(2, true),
            'title' => fake()->words(3, true),
            'starts_on' => CarbonImmutable::now()->startOfDay()->subDays(7),
            'ends_on' => CarbonImmutable::now()->startOfDay()->addDays(7),
            'points_per_upload' => null,
            'missed_upload_penalty' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }

    /**
     * A window that closed before today.
     */
    public function past(): static
    {
        return $this->state(fn (array $attributes): array => [
            'starts_on' => CarbonImmutable::now()->startOfDay()->subDays(30),
            'ends_on' => CarbonImmutable::now()->startOfDay()->subDays(10),
        ]);
    }

    public function worth(int $perUpload, ?int $penalty = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'points_per_upload' => $perUpload,
            'missed_upload_penalty' => $penalty,
        ]);
    }
}
