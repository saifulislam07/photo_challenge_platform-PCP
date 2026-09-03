<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\YearlyAwardFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A prize an admin handed out for a year.
 *
 * Not derived from the leaderboard. The standings are one input to the
 * decision, not the decision -- so the awards page shows both, and they are
 * allowed to disagree.
 *
 * @property int $id
 * @property int $year
 * @property int $user_id
 * @property string $title
 * @property string|null $description
 * @property int $position
 */
class YearlyAward extends Model
{
    /** @use HasFactory<YearlyAwardFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = ['year', 'user_id', 'title', 'description', 'position'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'position' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('awards')
            ->setDescriptionForEvent(fn (string $event): string => "Award \"{$this->title}\" ({$this->year}) {$event}");
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<YearlyAward>  $query
     * @return Builder<YearlyAward>
     */
    public function scopeForYear(Builder $query, int $year): Builder
    {
        return $query->where('year', $year);
    }
}
