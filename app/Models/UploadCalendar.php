<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UploadCalendarFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A challenge period: when uploads are open, and what a day is worth.
 *
 * Nothing can be uploaded on a date no active calendar covers. That is the
 * point of the model -- an admin decides when the challenge runs, rather than
 * it running forever by default. It also means the missed-day deduction has a
 * defensible scope: a member can only "miss" a day they were allowed to
 * upload on.
 *
 * @property int $id
 * @property string $title
 * @property string|null $theme
 * @property string|null $theme_description
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property int|null $points_per_upload
 * @property int|null $missed_upload_penalty
 * @property bool $is_active
 */
class UploadCalendar extends Model
{
    /** @use HasFactory<UploadCalendarFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'title',
        'theme',
        'theme_description',
        'starts_on',
        'ends_on',
        'points_per_upload',
        'missed_upload_penalty',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'points_per_upload' => 'integer',
            'missed_upload_penalty' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('upload-calendars')
            ->setDescriptionForEvent(fn (string $event): string => "Upload calendar \"{$this->title}\" {$event}");
    }

    /**
     * @return HasMany<PhotoUpload, $this>
     */
    public function photoUploads(): HasMany
    {
        return $this->hasMany(PhotoUpload::class);
    }

    /**
     * The active window covering a given date, or null if there is none.
     *
     * Ties are broken by the most recently created row: overlapping windows
     * are an admin mistake rather than a supported arrangement, and picking
     * the newest at least makes the mistake behave predictably instead of
     * depending on primary-key order.
     */
    public static function coveringDate(CarbonImmutable|Carbon|string $date): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  Builder<UploadCalendar>  $query
     * @return Builder<UploadCalendar>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function covers(CarbonImmutable|Carbon|string $date): bool
    {
        $date = CarbonImmutable::parse($date)->startOfDay();

        return $this->is_active
            && $date->greaterThanOrEqualTo($this->starts_on->startOfDay())
            && $date->lessThanOrEqualTo($this->ends_on->startOfDay());
    }
}
