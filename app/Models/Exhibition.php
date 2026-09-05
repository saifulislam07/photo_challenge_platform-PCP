<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExhibitionStatus;
use App\Enums\SelectionMode;
use App\Support\Admin\ExhibitionSettings;
use Carbon\CarbonImmutable;
use Database\Factories\ExhibitionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Scout\Searchable;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

/**
 * A curated exhibition: a theme, a window to submit against, and the judging
 * that follows in Phase 6.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $theme
 * @property string|null $description
 * @property CarbonImmutable $submission_start_at
 * @property CarbonImmutable $submission_end_at
 * @property ExhibitionStatus $status
 * @property int|null $max_drafts_per_user
 * @property SelectionMode $selection_mode
 * @property int $selection_value
 *
 * Populated only by the withCount() calls in the listings -- declared so the
 * views and controllers that read them are type-checked rather than guessed at.
 * @property-read int $submissions_count
 * @property-read int $submitted_count
 * @property-read int $selected_count
 */
class Exhibition extends Model implements HasMedia
{
    /** @use HasFactory<ExhibitionFactory> */
    use HasFactory;

    use HasSlug;
    use InteractsWithMedia;
    use LogsActivity;
    use Searchable;

    public const COVER_COLLECTION = 'cover';

    protected $fillable = [
        'title',
        'theme',
        'description',
        'submission_start_at',
        'submission_end_at',
        'status',
        'max_drafts_per_user',
        'selection_mode',
        'selection_value',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'submission_start_at' => 'immutable_datetime',
            'submission_end_at' => 'immutable_datetime',
            'status' => ExhibitionStatus::class,
            'max_drafts_per_user' => 'integer',
            'selection_mode' => SelectionMode::class,
            'selection_value' => 'integer',
        ];
    }

    /**
     * Slugs are generated once and then left alone: they end up in shared
     * links, and a renamed exhibition breaking every link to it is a worse
     * outcome than a slug that no longer matches the title.
     */
    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('title')
            ->saveSlugsTo('slug')
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('exhibitions')
            ->setDescriptionForEvent(fn (string $event): string => "Exhibition \"{$this->title}\" {$event}");
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COVER_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Wide rather than square: a cover is a banner across the top of the
        // exhibition page and a card in the archive listing.
        $this->addMediaConversion('thumbnail')
            ->performOnCollections(self::COVER_COLLECTION)
            ->fit(Fit::Crop, 600, 400)
            ->format('webp')
            ->quality(80);

        $this->addMediaConversion('banner')
            ->performOnCollections(self::COVER_COLLECTION)
            ->fit(Fit::Max, 1920, 1080)
            ->format('webp')
            ->quality(85);
    }

    public function coverUrl(string $conversion = 'banner'): ?string
    {
        $media = $this->getFirstMedia(self::COVER_COLLECTION);

        if ($media === null) {
            return null;
        }

        return $media->hasGeneratedConversion($conversion)
            ? $media->getUrl($conversion)
            : $media->getUrl();
    }

    /**
     * @return BelongsToMany<Sponsor, $this>
     */
    public function sponsors(): BelongsToMany
    {
        return $this->belongsToMany(Sponsor::class)->withTimestamps();
    }

    /**
     * @return HasMany<ExhibitionSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(ExhibitionSubmission::class);
    }

    /**
     * What judges score entries on here, in display order.
     *
     * @return HasMany<JudgingCriterion, $this>
     */
    public function judgingCriteria(): HasMany
    {
        return $this->hasMany(JudgingCriterion::class)->orderBy('position')->orderBy('id');
    }

    // -- the rules ----------------------------------------------------------

    /**
     * May members submit or edit entries right now?
     *
     * Published-ness comes from the status column; the window comes from the
     * dates, never from the status. That split is what makes a stale status
     * cosmetic: it can make a badge read wrong, but it cannot let somebody
     * submit outside their window or lock them out inside it.
     */
    public function isOpenForSubmissions(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->status->isPublic()
            && $this->status !== ExhibitionStatus::Closed
            && $at->betweenIncluded($this->submission_start_at, $this->submission_end_at);
    }

    /**
     * How many drafts one member may hold here, falling back to the site-wide
     * default when this exhibition does not set its own.
     */
    /**
     * The base limit, before anything a member has bought.
     *
     * Per-user entitlements are deliberately not resolved here: an Exhibition
     * does not know who is asking, and a method that silently depended on the
     * authenticated user would give different answers in a queue worker than
     * in a request. ExhibitionSubmissionService adds the member's share.
     */
    public function maxDraftsPerUser(): int
    {
        return $this->max_drafts_per_user ?? ExhibitionSettings::maxDraftsPerUser();
    }

    /**
     * What the status *should* be, given the clock.
     *
     * Only meaningful for an exhibition whose status follows the clock at all
     * -- a draft stays a draft until somebody publishes it, and a closed one
     * stays closed.
     */
    public function statusForClock(?CarbonImmutable $at = null): ExhibitionStatus
    {
        $at ??= CarbonImmutable::now();

        return match (true) {
            $at->lessThan($this->submission_start_at) => ExhibitionStatus::Upcoming,
            $at->greaterThan($this->submission_end_at) => ExhibitionStatus::Closed,
            default => ExhibitionStatus::Active,
        };
    }

    // -- scopes -------------------------------------------------------------

    /**
     * Everything members are allowed to see.
     *
     * @param  Builder<Exhibition>  $query
     * @return Builder<Exhibition>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNot('status', ExhibitionStatus::Draft);
    }

    /**
     * @param  Builder<Exhibition>  $query
     * @return Builder<Exhibition>
     */
    public function scopeOpen(Builder $query, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        return $query
            ->published()
            ->whereNot('status', ExhibitionStatus::Closed)
            ->where('submission_start_at', '<=', $at)
            ->where('submission_end_at', '>=', $at);
    }

    /**
     * What an exhibition is findable by.
     *
     * The description is stripped of its markup before indexing: it is
     * admin-authored rich text, and indexing the tags would let a search for
     * "strong" match every show that ever used bold.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'theme' => $this->theme,
            'description' => trim(strip_tags((string) $this->description)),
        ];
    }

    /**
     * Drafts are not findable.
     *
     * An exhibition is written, edited and scheduled long before anybody
     * should hear about it, and a search box that surfaced next month's theme
     * early would leak it.
     */
    public function shouldBeSearchable(): bool
    {
        return $this->status !== ExhibitionStatus::Draft;
    }
}
