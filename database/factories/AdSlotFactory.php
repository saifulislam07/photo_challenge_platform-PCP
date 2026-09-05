<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AdPosition;
use App\Enums\AdType;
use App\Models\AdSlot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdSlot>
 */
class AdSlotFactory extends Factory
{
    protected $model = AdSlot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sponsor_id' => null,
            'name' => fake()->unique()->words(2, true),
            'position' => AdPosition::HomeTopBanner,
            'type' => AdType::AdSense,
            'ad_code' => '<div class="ad">Sponsored</div>',
            'link_url' => null,
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => true,
            'priority' => 0,
        ];
    }

    public function inPosition(AdPosition $position): static
    {
        return $this->state(fn (array $attributes): array => ['position' => $position]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }

    /**
     * A direct banner with no image attached -- half-finished, and so not
     * renderable. Tests attach media themselves when they need a live one.
     */
    public function directBanner(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => AdType::DirectBanner,
            'ad_code' => null,
            'link_url' => 'https://example.com/sponsor',
        ]);
    }

    public function scheduled(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'starts_at' => $from,
            'ends_at' => $to,
        ]);
    }

    /** Its window has passed. */
    public function ended(): static
    {
        return $this->scheduled(
            CarbonImmutable::now()->subDays(30),
            CarbonImmutable::now()->subDay(),
        );
    }

    /** Its window has not opened yet. */
    public function upcoming(): static
    {
        return $this->scheduled(
            CarbonImmutable::now()->addDay(),
            CarbonImmutable::now()->addDays(30),
        );
    }
}
