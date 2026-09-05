<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UserSubscriptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What one member bought, and until when.
 *
 * @property int $id
 * @property int $user_id
 * @property int $membership_plan_id
 * @property SubscriptionStatus $status
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property array<string, int|bool>|null $benefits
 */
class UserSubscription extends Model
{
    /** @use HasFactory<UserSubscriptionFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'membership_plan_id', 'status', 'starts_at', 'ends_at', 'benefits',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'benefits' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MembershipPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MembershipPlan::class, 'membership_plan_id');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Active, and not yet run out.
     *
     * The clock is checked here as well as by the expiry command, because a
     * subscription that lapsed an hour ago must stop granting benefits an hour
     * ago -- not at whatever time the nightly sweep happens to run.
     */
    public function isCurrent(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->status === SubscriptionStatus::Active
            && ($this->ends_at === null || $this->ends_at->greaterThan($at));
    }

    /**
     * @param  Builder<UserSubscription>  $query
     * @return Builder<UserSubscription>
     */
    public function scopeCurrent(Builder $query, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        return $query
            ->where('status', SubscriptionStatus::Active)
            ->where(fn (Builder $inner) => $inner
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', $at));
    }
}
