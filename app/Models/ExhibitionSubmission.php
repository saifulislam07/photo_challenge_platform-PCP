<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Models\Concerns\Reactable;
use Carbon\CarbonImmutable;
use Database\Factories\ExhibitionSubmissionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * One member's entry into an exhibition.
 *
 * The image lives on this record's own `submission` collection, not on a
 * PhotoUpload. This is curated work chosen and prepared for a theme, not one of
 * the daily photos the member happened to take -- and tying the two together
 * would mean deleting a daily upload could gut an exhibition entry.
 *
 * @property int $id
 * @property int $exhibition_id
 * @property int $user_id
 * @property string|null $caption
 * @property SubmissionStatus $status
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $selected_at
 * @property CarbonImmutable|null $peoples_choice_at
 */
class ExhibitionSubmission extends Model implements HasMedia
{
    /** @use HasFactory<ExhibitionSubmissionFactory> */
    use HasFactory;

    use InteractsWithMedia;
    use Reactable;

    public const PHOTO_COLLECTION = 'submission';

    protected $fillable = [
        'exhibition_id',
        'user_id',
        'caption',
        'status',
        'submitted_at',
        'selected_at',
        'peoples_choice_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'submitted_at' => 'immutable_datetime',
            'selected_at' => 'immutable_datetime',
            'peoples_choice_at' => 'immutable_datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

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

    public function photoUrl(string $conversion = 'medium'): ?string
    {
        $media = $this->getFirstMedia(self::PHOTO_COLLECTION);

        if ($media === null) {
            return null;
        }

        // Conversions are queued, so a just-uploaded entry has no resized file
        // yet. Falling back keeps the member looking at their own photo rather
        // than a placeholder.
        return $media->hasGeneratedConversion($conversion)
            ? $media->getUrl($conversion)
            : $media->getUrl();
    }

    /**
     * @return BelongsTo<Exhibition, $this>
     */
    public function exhibition(): BelongsTo
    {
        return $this->belongsTo(Exhibition::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isDraft(): bool
    {
        return $this->status === SubmissionStatus::Draft;
    }

    public function isSelected(): bool
    {
        return $this->selected_at !== null;
    }

    /**
     * Voted for by the public.
     *
     * The voting itself arrives in Phase 8; until then this is always false and
     * the badge simply does not render. There is no Judges' Choice equivalent
     * here on purpose -- that one is whichever selected entry scored highest,
     * which JudgingService already knows, and storing it would be a second copy
     * of an answer a re-judge could leave stale.
     */
    public function isPeoplesChoice(): bool
    {
        return $this->peoples_choice_at !== null;
    }

    /**
     * Every mark this entry has been given.
     *
     * @return HasMany<JudgeScore, $this>
     */
    public function judgeScores(): HasMany
    {
        return $this->hasMany(JudgeScore::class, 'exhibition_submission_id');
    }

    /**
     * The public votes for this entry (Phase 8).
     *
     * @return HasMany<ExhibitionVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(ExhibitionVote::class, 'exhibition_submission_id');
    }

    /**
     * @param  Builder<ExhibitionSubmission>  $query
     * @return Builder<ExhibitionSubmission>
     */
    public function scopeSelected(Builder $query): Builder
    {
        return $query->whereNotNull('selected_at');
    }

    /**
     * @param  Builder<ExhibitionSubmission>  $query
     * @return Builder<ExhibitionSubmission>
     */
    public function scopeDrafts(Builder $query): Builder
    {
        return $query->where('status', SubmissionStatus::Draft);
    }

    /**
     * @param  Builder<ExhibitionSubmission>  $query
     * @return Builder<ExhibitionSubmission>
     */
    public function scopeSubmitted(Builder $query): Builder
    {
        return $query->where('status', SubmissionStatus::Submitted);
    }

    /**
     * @param  Builder<ExhibitionSubmission>  $query
     * @return Builder<ExhibitionSubmission>
     */
    public function scopeForUser(Builder $query, User|int $user): Builder
    {
        return $query->where('user_id', $user instanceof User ? $user->getKey() : $user);
    }
}
