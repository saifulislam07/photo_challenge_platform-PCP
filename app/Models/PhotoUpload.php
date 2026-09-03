<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PhotoUploadStatus;
use App\Models\Concerns\Reactable;
use Carbon\CarbonImmutable;
use Database\Factories\PhotoUploadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One photo submitted for the daily challenge.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $upload_calendar_id
 * @property string|null $caption
 * @property CarbonImmutable $uploaded_on
 * @property CarbonImmutable $uploaded_at
 * @property PhotoUploadStatus $status
 */
class PhotoUpload extends Model implements HasMedia
{
    /** @use HasFactory<PhotoUploadFactory> */
    use HasFactory;

    use InteractsWithMedia;
    use Reactable;

    public const PHOTO_COLLECTION = 'daily_photos';

    protected $fillable = [
        'user_id',
        'upload_calendar_id',
        'caption',
        'uploaded_on',
        'uploaded_at',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'uploaded_on' => 'immutable_date',
            'uploaded_at' => 'immutable_datetime',
            'status' => PhotoUploadStatus::class,
        ];
    }

    /**
     * singleFile(): one photo per submission. A re-upload replaces the image
     * rather than stacking a second one behind it, so "the photo" is never
     * ambiguous.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Three sizes, as the brief asks: the original as uploaded, a `medium` for
     * feed and gallery views, and a `thumbnail` for grids and avatars.
     *
     * Queued, unlike the avatar conversions: these are full-resolution camera
     * files and there may be thousands arriving in the same evening, so they
     * belong on the `media` queue and its own Horizon supervisor rather than
     * in the request that uploaded them.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumbnail')
            ->performOnCollections(self::PHOTO_COLLECTION)
            ->fit(Fit::Crop, 400, 400)
            ->format('webp')
            ->quality(80);

        $this->addMediaConversion('medium')
            ->performOnCollections(self::PHOTO_COLLECTION)
            ->fit(Fit::Max, 1600, 1600)
            ->format('webp')
            ->quality(85);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<UploadCalendar, $this>
     */
    public function uploadCalendar(): BelongsTo
    {
        return $this->belongsTo(UploadCalendar::class);
    }

    /**
     * The ledger entries this upload caused.
     *
     * @return MorphMany<PointsLogEntry, $this>
     */
    public function pointsEntries(): MorphMany
    {
        return $this->morphMany(PointsLogEntry::class, 'related');
    }

    public function photoUrl(string $conversion = 'medium'): ?string
    {
        $media = $this->getFirstMedia(self::PHOTO_COLLECTION);

        if ($media === null) {
            return null;
        }

        // Conversions are queued, so for the first moments of a photo's life
        // the resized file does not exist yet. Falling back to the original
        // shows the member their own photo immediately instead of a broken
        // image that fixes itself a minute later.
        return $media->hasGeneratedConversion($conversion)
            ? $media->getUrl($conversion)
            : $media->getUrl();
    }

    /**
     * Photos that count towards the challenge.
     *
     * @param  Builder<PhotoUpload>  $query
     * @return Builder<PhotoUpload>
     */
    public function scopeCounting(Builder $query): Builder
    {
        return $query->whereNot('status', PhotoUploadStatus::Rejected);
    }

    /**
     * @param  Builder<PhotoUpload>  $query
     * @return Builder<PhotoUpload>
     */
    public function scopeForDate(Builder $query, CarbonImmutable|Carbon|string $date): Builder
    {
        return $query->whereDate('uploaded_on', $date);
    }

    /**
     * Photos anybody may see.
     *
     * The flag lives on the member, so switching it off hides everything they
     * have ever uploaded rather than only what comes next -- which is what
     * somebody asking not to be seen means by it.
     *
     * counting() is folded in deliberately: a rejected photograph is not
     * public, and leaving the two scopes to be remembered separately is how a
     * moderated upload ends up on a feed.
     *
     * @param  Builder<PhotoUpload>  $query
     * @return Builder<PhotoUpload>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->counting()
            ->whereHas('user', fn (Builder $user) => $user->where('shares_daily_photos', true));
    }
}
