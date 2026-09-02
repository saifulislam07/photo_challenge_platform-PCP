<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PointsReason;
use Database\Factories\PointsLogEntryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One movement in a member's points ledger.
 *
 * Append-only by convention: a mistake is corrected with a compensating entry,
 * not by editing or deleting one. A member's total is the sum of their rows, so
 * a figure on a leaderboard can always be traced to the events behind it --
 * which a `users.points` counter, updated in place, could never do.
 *
 * Named PointsLogEntry rather than PointsLog because a single row is one entry;
 * the log is the table. Points at the `points_log` table the brief names.
 *
 * @property int $id
 * @property int $user_id
 * @property int $points
 * @property PointsReason $reason
 * @property string|null $related_type
 * @property int|null $related_id
 * @property Carbon $created_at
 */
class PointsLogEntry extends Model
{
    /** @use HasFactory<PointsLogEntryFactory> */
    use HasFactory;

    protected $table = 'points_log';

    protected $fillable = [
        'user_id',
        'points',
        'reason',
        'related_type',
        'related_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'reason' => PointsReason::class,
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
     * The thing that caused this entry -- an upload, an exhibition selection.
     *
     * Not constrained by a foreign key: an entry has to stay readable after
     * whatever caused it is gone. "You lost 5 points on 3 March" is still true
     * once the upload it refers to has been deleted.
     *
     * @return MorphTo<Model, $this>
     */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    public function isCredit(): bool
    {
        return $this->points >= 0;
    }

    /**
     * @param  Builder<PointsLogEntry>  $query
     * @return Builder<PointsLogEntry>
     */
    public function scopeForUser(Builder $query, User|int $user): Builder
    {
        return $query->where('user_id', $user instanceof User ? $user->getKey() : $user);
    }
}
