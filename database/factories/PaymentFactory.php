<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\UserSubscription;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_subscription_id' => UserSubscription::factory(),
            'gateway' => 'fake',
            'reference' => fake()->unique()->uuid(),
            'amount' => 49900,
            'currency' => 'BDT',
            'status' => PaymentStatus::Pending,
            'payload' => null,
            'paid_at' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Paid,
            'paid_at' => CarbonImmutable::now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes): array => ['status' => PaymentStatus::Failed]);
    }
}
