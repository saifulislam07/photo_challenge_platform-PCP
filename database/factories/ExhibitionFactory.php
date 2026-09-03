<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExhibitionStatus;
use App\Enums\SelectionMode;
use App\Models\Exhibition;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exhibition>
 */
class ExhibitionFactory extends Factory
{
    protected $model = Exhibition::class;

    /**
     * Defaults to an exhibition that is open right now, because that is the
     * state most tests need before anything can be submitted.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(3, true),
            'theme' => fake()->words(2, true),
            'description' => '<p>'.fake()->paragraph().'</p>',
            'submission_start_at' => CarbonImmutable::now()->subDays(3),
            'submission_end_at' => CarbonImmutable::now()->addDays(7),
            'status' => ExhibitionStatus::Active,
            'max_drafts_per_user' => null,
            'selection_mode' => SelectionMode::Fixed,
            'selection_value' => 10,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => ExhibitionStatus::Draft]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => ExhibitionStatus::Closed]);
    }

    /**
     * Published, but the window has not opened yet.
     */
    public function upcoming(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ExhibitionStatus::Upcoming,
            'submission_start_at' => CarbonImmutable::now()->addDays(3),
            'submission_end_at' => CarbonImmutable::now()->addDays(20),
        ]);
    }

    /**
     * Published, but the window has already passed.
     */
    public function past(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => ExhibitionStatus::Closed,
            'submission_start_at' => CarbonImmutable::now()->subDays(30),
            'submission_end_at' => CarbonImmutable::now()->subDays(10),
        ]);
    }

    /**
     * Take a fixed number of entries.
     */
    public function taking(int $count): static
    {
        return $this->state(fn (array $attributes): array => [
            'selection_mode' => SelectionMode::Fixed,
            'selection_value' => $count,
        ]);
    }

    /**
     * Take a percentage of the judged entries.
     */
    public function takingPercent(int $percent): static
    {
        return $this->state(fn (array $attributes): array => [
            'selection_mode' => SelectionMode::Percentage,
            'selection_value' => $percent,
        ]);
    }

    public function allowingDrafts(int $max): static
    {
        return $this->state(fn (array $attributes): array => ['max_drafts_per_user' => $max]);
    }
}
