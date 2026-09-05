<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt to pay for a subscription.
 *
 * A row per attempt, not per subscription: a member whose first card is
 * declined and whose second works has two payments and one subscription, and
 * conflating them loses the record of the first.
 *
 * @property int $id
 * @property int $user_subscription_id
 * @property string $gateway
 * @property string|null $reference
 * @property int $amount
 * @property string $currency
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $payload
 * @property CarbonImmutable|null $paid_at
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'user_subscription_id', 'gateway', 'reference',
        'amount', 'currency', 'status', 'payload', 'paid_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'status' => PaymentStatus::class,
            'payload' => 'array',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<UserSubscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(UserSubscription::class, 'user_subscription_id');
    }
}
