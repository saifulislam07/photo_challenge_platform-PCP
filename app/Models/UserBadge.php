<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's earned badge.
 *
 * A model rather than a bare pivot because the profile lists these with their
 * award dates, and "when did you earn this" is the part members care about.
 *
 * @property int $id
 * @property int $user_id
 * @property int $badge_id
 * @property CarbonImmutable $awarded_at
 */
class UserBadge extends Model
{
    protected $table = 'user_badges';

    protected $fillable = ['user_id', 'badge_id', 'awarded_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['awarded_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Badge, $this>
     */
    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }
}
